<?php

namespace App\Models;

use Database\Factories\StaffTodoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'title',
    'notes',
    'priority',
    'is_shared',
    'is_completed',
    'completed_at',
    'completed_by_user_id',
    'due_date',
])]
class StaffTodo extends Model
{
    /** @use HasFactory<StaffTodoFactory> */
    use HasFactory;

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_HIGH = 'high';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => self::PRIORITY_NORMAL,
        'is_shared' => false,
        'is_completed' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_shared' => 'boolean',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
            'due_date' => 'date',
        ];
    }

    /**
     * Staff user who created this task.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Staff user who marked this task complete.
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * Scope to tasks visible to the given staff member (own tasks + shared team tasks).
     *
     * @param  Builder<StaffTodo>  $query
     * @return Builder<StaffTodo>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('user_id', $user->id)
                ->orWhere('is_shared', true);
        });
    }

    /**
     * Determine whether the given user can edit, toggle, or delete this task.
     */
    public function isManageableBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id
            || (bool) $this->is_shared
            || $user->isAdmin();
    }
}
