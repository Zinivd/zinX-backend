<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Project::query();

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('client_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('contact', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = $request->get('per_page', 10);
        $projects = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'status' => true,
            'data'   => $projects->map(fn($p) => $this->formatProject($p)),
            'meta'   => [
                'current_page' => $projects->currentPage(),
                'last_page'    => $projects->lastPage(),
                'per_page'     => $projects->perPage(),
                'total'        => $projects->total(),
            ],
        ]);
    }

    /**
     * GET /api/projects/all — for task dropdown
     */
    public function all(): JsonResponse
    {
        $projects = Project::where('is_active', true)
            ->select('id', 'name', 'client_name')
            ->orderBy('name')
            ->get();

        return response()->json(['status' => true, 'data' => $projects]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'client_name' => 'required|string|max:255',
            'email'       => 'nullable|email',
            'contact'     => 'nullable|string|max:15',
            'address'     => 'nullable|string',
            'gst_no'      => 'nullable|string|max:20',
            'quotation'   => 'nullable|numeric|min:0',
            'type'        => 'nullable|in:Fixed,Hourly,Monthly',
            'deadline'    => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $request->only([
            'name', 'client_name', 'email', 'contact', 'address', 'gst_no', 'quotation', 'type', 'deadline',
        ]);
        $data['created_by'] = auth()->id();

        $project = Project::create($data);

        return response()->json([
            'status'  => true,
            'message' => 'Project created successfully',
            'data'    => $this->formatProject($project),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['status' => false, 'message' => 'Project not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->formatProject($project)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['status' => false, 'message' => 'Project not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|required|string|max:255',
            'client_name' => 'sometimes|required|string|max:255',
            'email'       => 'nullable|email',
            'contact'     => 'nullable|string|max:15',
            'address'     => 'nullable|string',
            'gst_no'      => 'nullable|string|max:20',
            'quotation'   => 'nullable|numeric|min:0',
            'type'        => 'nullable|in:Fixed,Hourly,Monthly',
            'deadline'    => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $project->update($request->only([
            'name', 'client_name', 'email', 'contact', 'address', 'gst_no', 'quotation', 'type', 'deadline',
        ]));

        return response()->json([
            'status'  => true,
            'message' => 'Project updated successfully',
            'data'    => $this->formatProject($project->fresh()),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['status' => false, 'message' => 'Project not found'], 404);
        }

        $project->delete();

        return response()->json(['status' => true, 'message' => 'Project deleted successfully']);
    }

    public function toggleStatus(int $id): JsonResponse
    {
        $project = Project::find($id);
        if (!$project) {
            return response()->json(['status' => false, 'message' => 'Project not found'], 404);
        }

        $project->update(['is_active' => !$project->is_active]);
        $status = $project->is_active ? 'activated' : 'deactivated';

        return response()->json([
            'status'    => true,
            'message'   => "Project {$status} successfully",
            'is_active' => $project->is_active,
        ]);
    }

    private function formatProject(Project $p): array
    {
        return [
            'id'          => $p->id,
            'name'        => $p->name,
            'client_name' => $p->client_name,
            'email'       => $p->email,
            'contact'     => $p->contact,
            'address'     => $p->address,
            'gst_no'      => $p->gst_no,
            'quotation'   => $p->quotation,
            'type'        => $p->type,
            'deadline'    => $p->deadline?->toDateString(),
            'is_active'   => (bool) $p->is_active,
            'created_at'  => $p->created_at?->toDateTimeString(),
        ];
    }
}
