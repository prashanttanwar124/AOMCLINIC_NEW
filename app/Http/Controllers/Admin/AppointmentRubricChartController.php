<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Appointments\StoreAppointmentRubricChartRequest;
use App\Http\Requests\Admin\Appointments\UpdateAppointmentRubricChartRequest;
use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\BookingSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AppointmentRubricChartController extends Controller
{
    /**
     * List all rubric chart images attached to an appointment.
     */
    public function index(Appointment $appointment): JsonResponse
    {
        $charts = $appointment->rubricCharts()
            ->with('uploader:id,name')
            ->get()
            ->map(fn (AppointmentRubricChart $chart): array => $this->serializeChart($chart))
            ->values();

        return response()->json([
            'charts' => $charts,
            'totalCount' => $charts->count(),
        ]);
    }

    /**
     * Upload one or more rubric chart images for an appointment.
     */
    public function store(StoreAppointmentRubricChartRequest $request, Appointment $appointment): JsonResponse
    {
        /** @var list<UploadedFile> $files */
        $files = $request->file('images', []);
        $caption = filled($request->input('caption'))
            ? trim((string) $request->input('caption'))
            : null;
        $userId = $request->user()?->id;

        $appointment->loadMissing('patient:id,name');
        $directory = "rubric-charts/{$appointment->id}";
        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);
        $existingStems = $appointment->rubricCharts()
            ->pluck('original_name')
            ->map(fn (string $name): string => strtolower((string) pathinfo($name, PATHINFO_FILENAME)))
            ->all();

        $storedPaths = [];

        try {
            $created = DB::transaction(function () use (
                $files,
                $appointment,
                $directory,
                $userId,
                $caption,
                &$existingStems,
                &$storedPaths,
            ) {
                $createdCharts = collect();

                foreach ($files as $file) {
                    $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png');
                    if ($extension === 'jpeg') {
                        $extension = 'jpg';
                    }

                    $generatedFilename = $this->buildRubricFilename(
                        $appointment,
                        $extension,
                        $existingStems,
                    );
                    $existingStems[] = strtolower((string) pathinfo($generatedFilename, PATHINFO_FILENAME));

                    $filePath = $file->store($directory, AppointmentRubricChart::STORAGE_DISK);

                    if ($filePath === false || $filePath === '') {
                        throw new RuntimeException('Failed to store rubric chart image.');
                    }

                    $storedPaths[] = $filePath;

                    $chart = $appointment->rubricCharts()->create([
                        'uploaded_by' => $userId,
                        'file_path' => $filePath,
                        'original_name' => Str::limit($generatedFilename, 250, ''),
                        'mime_type' => (string) ($file->getMimeType() ?: 'image/png'),
                        'file_size' => (int) ($file->getSize() ?: 0),
                        'caption' => $caption,
                    ]);

                    $chart->load('uploader:id,name');
                    $createdCharts->push($this->serializeChart($chart));
                }

                return $createdCharts;
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $storedPath) {
                if ($disk->exists($storedPath)) {
                    $disk->delete($storedPath);
                }
            }

            throw $exception;
        }

        $totalCount = $appointment->rubricCharts()->count();
        $uploadedCount = $created->count();

        return response()->json([
            'charts' => $created->values(),
            'totalCount' => $totalCount,
            'toast' => [
                'type' => 'success',
                'message' => $uploadedCount === 1
                    ? 'Rubric chart image uploaded.'
                    : "{$uploadedCount} rubric chart images uploaded.",
            ],
        ], 201);
    }

    /**
     * Stream an authenticated rubric chart image inline or as a download.
     */
    public function show(Request $request, Appointment $appointment, AppointmentRubricChart $rubricChart): StreamedResponse
    {
        abort_unless($rubricChart->appointment_id === $appointment->id, 404);

        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);
        abort_unless($disk->exists($rubricChart->file_path), 404);

        $safeDownloadName = Str::of($rubricChart->original_name)
            ->replace(['/', '\\', '"'], '-')
            ->trim()
            ->value() ?: 'rubric-chart.png';

        if ($request->boolean('download')) {
            return $disk->download($rubricChart->file_path, $safeDownloadName, [
                'Content-Type' => $rubricChart->mime_type,
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $disk->response($rubricChart->file_path, $safeDownloadName, [
            'Content-Type' => $rubricChart->mime_type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Update the caption/label of a rubric chart image.
     */
    public function update(
        UpdateAppointmentRubricChartRequest $request,
        Appointment $appointment,
        AppointmentRubricChart $rubricChart,
    ): JsonResponse {
        abort_unless($rubricChart->appointment_id === $appointment->id, 404);

        $caption = filled($request->input('caption'))
            ? trim((string) $request->input('caption'))
            : null;

        $rubricChart->update([
            'caption' => $caption,
        ]);

        $rubricChart->load('uploader:id,name');

        return response()->json([
            'chart' => $this->serializeChart($rubricChart),
            'toast' => [
                'type' => 'success',
                'message' => 'Rubric chart note updated.',
            ],
        ]);
    }

    /**
     * Delete a rubric chart image and remove its stored file.
     */
    public function destroy(Appointment $appointment, AppointmentRubricChart $rubricChart): JsonResponse
    {
        abort_unless($rubricChart->appointment_id === $appointment->id, 404);

        $deletedId = $rubricChart->id;
        $filePath = $rubricChart->file_path;

        $totalCount = DB::transaction(function () use ($appointment, $rubricChart): int {
            $rubricChart->delete();

            return $appointment->rubricCharts()->count();
        });

        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);
        if (filled($filePath) && $disk->exists($filePath)) {
            $disk->delete($filePath);
        }

        return response()->json([
            'deletedId' => $deletedId,
            'totalCount' => $totalCount,
            'toast' => [
                'type' => 'success',
                'message' => 'Rubric chart image removed.',
            ],
        ]);
    }

    /**
     * Build a unique display filename using patient first name, token number, and appointment date.
     *
     * @param  list<string>  $existingStems
     */
    private function buildRubricFilename(
        Appointment $appointment,
        string $extension,
        array $existingStems,
    ): string {
        $rawName = trim((string) ($appointment->patient?->name ?? ''));
        $firstWord = preg_split('/\s+/', $rawName, 2)[0] ?? '';
        $cleanFirstName = preg_replace('/[^A-Za-z0-9]+/', '', Str::ascii($firstWord)) ?? '';
        $firstName = $cleanFirstName !== '' ? Str::title(Str::limit($cleanFirstName, 40, '')) : 'Patient';

        $rawToken = trim((string) ($appointment->appointment_number ?: $appointment->appointment_order ?: $appointment->id));
        $cleanToken = preg_replace('/[^A-Za-z0-9]+/', '', $rawToken) ?? '';
        if ($cleanToken === '') {
            $cleanToken = (string) $appointment->id;
        }
        $cleanToken = Str::limit($cleanToken, 30, '');
        if (ctype_digit($cleanToken)) {
            $cleanToken = str_pad($cleanToken, 2, '0', STR_PAD_LEFT);
        }

        $dateLabel = ($appointment->appointment_date ?? BookingSetting::clinicToday())->format('d-M-Y');
        $baseName = "{$firstName}_Token-{$cleanToken}_{$dateLabel}";

        $stem = $baseName;
        $candidate = "{$stem}.{$extension}";
        $sequence = 2;

        while (in_array(strtolower($stem), $existingStems, true)) {
            $stem = "{$baseName}_{$sequence}";
            $candidate = "{$stem}.{$extension}";
            $sequence++;
        }

        return $candidate;
    }

    /**
     * Format a rubric chart record for the admin appointment detail dialog.
     *
     * @return array<string, mixed>
     */
    private function serializeChart(AppointmentRubricChart $chart): array
    {
        $showUrl = route('admin.appointments.rubric-charts.show', [
            'appointment' => $chart->appointment_id,
            'rubricChart' => $chart->id,
        ]);

        return [
            'id' => $chart->id,
            'appointmentId' => $chart->appointment_id,
            'originalName' => $chart->original_name,
            'caption' => $chart->caption,
            'mimeType' => $chart->mime_type,
            'fileSize' => $chart->file_size,
            'fileSizeLabel' => $chart->formattedFileSize(),
            'url' => $showUrl,
            'downloadUrl' => $showUrl.'?download=1',
            'uploadedByName' => $chart->uploader?->name,
            'createdAtLabel' => $chart->created_at
                ? $chart->created_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A')
                : null,
        ];
    }
}
