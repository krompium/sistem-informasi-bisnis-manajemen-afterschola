<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskDependencyRequest;
use App\Http\Resources\TaskDependencyResource;
use App\Models\Task;
use App\Models\TaskDependency;
use Illuminate\Validation\ValidationException;

class TaskDependencyController extends Controller
{
    // Prasyarat satu task (task yang harus selesai lebih dulu).
    public function index(Task $task)
    {
        $this->authorize('view', $task);

        return TaskDependencyResource::collection(
            $task->dependencies()->with('prerequisite')->orderBy('id')->get()
        );
    }

    public function store(StoreTaskDependencyRequest $request, Task $task)
    {
        $data = $request->validated();
        $dependsOnId = (int) ($data['depends_on_id'] ?? 0);

        // G-04: Reject direct self-dependency and multi-hop circular dependency chains (A -> B -> ... -> A).
        if ($dependsOnId === (int) $task->id || $this->createsCycle((int) $task->id, $dependsOnId)) {
            throw ValidationException::withMessages([
                'depends_on_id' => ['Dependensi melingkar terdeteksi: tugas prasyarat sudah bergantung pada tugas ini.'],
            ]);
        }

        $dependency = $task->dependencies()->create($data);

        return new TaskDependencyResource($dependency->load('prerequisite'));
    }

    private function createsCycle(int $sourceTaskId, int $targetPrerequisiteId): bool
    {
        $visited = [$sourceTaskId => true];
        $frontier = [$targetPrerequisiteId];

        while ($frontier !== []) {
            $nextIds = TaskDependency::whereIn('task_id', $frontier)
                ->pluck('depends_on_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $frontier = [];
            foreach ($nextIds as $nid) {
                if ($nid === $sourceTaskId) {
                    return true;
                }
                if (! isset($visited[$nid])) {
                    $visited[$nid] = true;
                    $frontier[] = $nid;
                }
            }
        }

        return false;
    }

    public function destroy(TaskDependency $dependency)
    {
        $this->authorize('update', $dependency->task);

        $dependency->delete();

        return response()->noContent();
    }
}
