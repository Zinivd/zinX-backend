<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Task::with(['project:id,name', 'employees:id,name,profile_image']);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('project', fn($pq) => $pq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($project_id = $request->get('project_id')) {
            $query->where('project_id', $project_id);
        }

        $perPage = $request->get('per_page', 10);
        $tasks = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'status' => true,
            'data'   => $tasks->map(fn($t) => $this->formatTask($t)),
            'meta'   => [
                'current_page' => $tasks->currentPage(),
                'last_page'    => $tasks->lastPage(),
                'per_page'     => $tasks->perPage(),
                'total'        => $tasks->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'project_id'  => 'required|exists:projects,id',
            'employees'   => 'required|array|min:1',
            'employees.*' => 'exists:employees,id',
            'start_date'  => 'nullable|date',
            'end_date'    => 'nullable|date|after_or_equal:start_date',
            'status'      => 'nullable|in:Opened,In Progress,Completed,Closed',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $task = Task::create([
            'name'        => $request->name,
            'project_id'  => $request->project_id,
            'start_date'  => $request->start_date,
            'end_date'    => $request->end_date,
            'status'      => $request->status ?? 'Opened',
            'description' => $request->description,
            'created_by'  => auth()->id(),
        ]);

        $task->employees()->sync($request->employees);
        $task->load(['project:id,name', 'employees:id,name,profile_image']);

        return response()->json([
            'status'  => true,
            'message' => 'Task created successfully',
            'data'    => $this->formatTask($task),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $task = Task::with(['project:id,name', 'employees:id,name,profile_image'])->find($id);

        if (!$task) {
            return response()->json(['status' => false, 'message' => 'Task not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->formatTask($task)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $task = Task::find($id);

        if (!$task) {
            return response()->json(['status' => false, 'message' => 'Task not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|required|string|max:255',
            'project_id'  => 'sometimes|required|exists:projects,id',
            'employees'   => 'sometimes|required|array|min:1',
            'employees.*' => 'exists:employees,id',
            'start_date'  => 'nullable|date',
            'end_date'    => 'nullable|date',
            'status'      => 'nullable|in:Opened,In Progress,Completed,Closed',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $task->update($request->only([
            'name', 'project_id', 'start_date', 'end_date', 'status', 'description',
        ]));

        if ($request->has('employees')) {
            $task->employees()->sync($request->employees);
        }

        $task->load(['project:id,name', 'employees:id,name,profile_image']);

        return response()->json([
            'status'  => true,
            'message' => 'Task updated successfully',
            'data'    => $this->formatTask($task),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $task = Task::find($id);
        if (!$task) {
            return response()->json(['status' => false, 'message' => 'Task not found'], 404);
        }

        $task->employees()->detach();
        $task->delete();

        return response()->json(['status' => true, 'message' => 'Task deleted successfully']);
    }

    private function formatTask(Task $t): array
    {
        return [
            'id'          => $t->id,
            'name'        => $t->name,
            'project_id'  => $t->project_id,
            'project'     => $t->project ? ['id' => $t->project->id, 'name' => $t->project->name] : null,
            'employees'   => $t->employees->map(fn($e) => [
                'id'            => $e->id,
                'name'          => $e->name,
                'profile_image' => $e->profile_image ? asset('storage/' . $e->profile_image) : null,
            ])->toArray(),
            'employee_ids' => $t->employees->pluck('id')->toArray(),
            'start_date'  => $t->start_date?->toDateString(),
            'end_date'    => $t->end_date?->toDateString(),
            'status'      => $t->status,
            'description' => $t->description,
            'created_at'  => $t->created_at?->toDateTimeString(),
        ];
    }
}
