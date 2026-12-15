<?php

namespace App\Console\Commands;

use App\Models\Patient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('clinic:link-duplicate-phones
    {--dry-run : Preview duplicate primary phone groups without modifying data}')]
#[Description('Link duplicate primary patient accounts sharing the same normalized phone as dependents under one canonical primary account')]
class LinkDuplicatePatientPhonesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $duplicatePhones = Patient::query()
            ->whereNull('parent_id')
            ->whereNotNull('normalized_phone')
            ->where('normalized_phone', '!=', '')
            ->select('normalized_phone')
            ->groupBy('normalized_phone')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('normalized_phone')
            ->pluck('normalized_phone');

        if ($duplicatePhones->isEmpty()) {
            $this->info('No duplicate primary phone numbers found.');

            return self::SUCCESS;
        }

        $groupsProcessed = 0;
        $linkedSecondaries = 0;
        $reparentedChildren = 0;

        foreach ($duplicatePhones as $normalizedPhone) {
            $candidates = Patient::query()
                ->whereNull('parent_id')
                ->where('normalized_phone', $normalizedPhone)
                ->withCount(['children', 'appointments'])
                ->get()
                ->sort(fn (Patient $a, Patient $b): int => $this->comparePrimaryPriority($a, $b))
                ->values();

            if ($candidates->count() < 2) {
                continue;
            }

            /** @var Patient $primary */
            $primary = $candidates->first();
            $secondaries = $candidates->slice(1)->values();

            $groupsProcessed++;

            if ($dryRun) {
                $secondaryIds = $secondaries->pluck('id')->all();
                $childCount = Patient::query()->whereIn('parent_id', $secondaryIds)->count();
                $linkedSecondaries += $secondaries->count();
                $reparentedChildren += $childCount;

                continue;
            }

            [$linkedInGroup, $reparentedInGroup] = DB::transaction(function () use ($primary, $secondaries): array {
                $linked = 0;
                $reparented = 0;

                foreach ($secondaries as $secondary) {
                    $movedChildren = Patient::query()
                        ->where('parent_id', $secondary->id)
                        ->update(['parent_id' => $primary->id]);

                    $reparented += $movedChildren;

                    $secondary->forceFill([
                        'parent_id' => $primary->id,
                        'phone' => null,
                        'country_code' => $primary->country_code ?: ($secondary->country_code ?: 'IN'),
                        'country_calling_code' => $primary->country_calling_code ?: ($secondary->country_calling_code ?: '91'),
                    ])->save();

                    $linked++;
                }

                return [$linked, $reparented];
            });

            $linkedSecondaries += $linkedInGroup;
            $reparentedChildren += $reparentedInGroup;
        }

        $prefix = $dryRun ? '[Dry Run] ' : '';

        $this->info(
            "{$prefix}Linked {$linkedSecondaries} duplicate primary accounts across {$groupsProcessed} phone numbers (re-parented {$reparentedChildren} dependents)."
        );

        return self::SUCCESS;
    }

    /**
     * Compare two candidate primary patients; negative means $a is preferred over $b.
     */
    private function comparePrimaryPriority(Patient $a, Patient $b): int
    {
        $childrenDiff = (int) ($b->children_count ?? 0) <=> (int) ($a->children_count ?? 0);

        if ($childrenDiff !== 0) {
            return $childrenDiff;
        }

        $appointmentsDiff = (int) ($b->appointments_count ?? 0) <=> (int) ($a->appointments_count ?? 0);

        if ($appointmentsDiff !== 0) {
            return $appointmentsDiff;
        }

        $emailDiff = ($this->hasRealEmail($b->email) ? 1 : 0) <=> ($this->hasRealEmail($a->email) ? 1 : 0);

        if ($emailDiff !== 0) {
            return $emailDiff;
        }

        return $a->id <=> $b->id;
    }

    /**
     * Check whether an email looks like a real user-supplied address rather than a legacy numeric placeholder.
     */
    private function hasRealEmail(?string $email): bool
    {
        if (! filled($email)) {
            return false;
        }

        $trimmed = trim((string) $email);

        if (! filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return preg_match('/^\d+[a-z]?\d*@/i', $trimmed) !== 1;
    }
}
