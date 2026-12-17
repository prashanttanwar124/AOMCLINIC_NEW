<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStaffTodoRequest;
use App\Http\Requests\Admin\UpdateStaffTodoRequest;
use App\Models\StaffTodo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffTodoController extends Controller
{
    /**
     * Create a new personal or shared clinic team task.
     */
    public function store(StoreStaffTodoRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        StaffTodo::query()->create([
            'user_id' => $user->id,
            'title' => $validated['title'],
            'notes' => $validated['notes'] ?? null,
            'priority' => $validated['priority'] ?? StaffTodo::PRIORITY_NORMAL,
            'is_shared' => (bool) ($validated['is_shared'] ?? false),
            'due_date' => $validated['due_date'] ?? null,
        ]);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Task added to your checklist.',
        ]);
    }

    /**
     * Update or toggle completion on a personal or shared clinic task.
     */
    public function update(UpdateStaffTodoRequest $request, StaffTodo $staffTodo): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $updates = [];

        foreach (['title', 'notes', 'priority', 'is_shared', 'due_date'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field];
            }
        }

        if (array_key_exists('is_completed', $validated)) {
            $isCompleted = (bool) $validated['is_completed'];
            $updates['is_completed'] = $isCompleted;
            $updates['completed_at'] = $isCompleted ? now() : null;
            $updates['completed_by_user_id'] = $isCompleted ? $user->id : null;
        }

        if ($updates !== []) {
            $staffTodo->update($updates);
        }

        return redirect()->back();
    }

    /**
     * Delete a personal or shared clinic task.
     */
    public function destroy(Request $request, StaffTodo $staffTodo): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($staffTodo->isManageableBy($user), 403);

        $staffTodo->delete();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Task removed.',
        ]);
    }
}
