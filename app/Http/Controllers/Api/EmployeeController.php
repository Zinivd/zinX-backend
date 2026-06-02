<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class EmployeeController extends Controller
{
    /**
     * GET /api/employees
     * List all employees with search & pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Employee::query();

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('designation', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('contact', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        // Filter active/inactive
        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $employees = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'status' => true,
            'data'   => $employees->map(fn($emp) => $this->formatEmployee($emp)),
            'meta'   => [
                'current_page' => $employees->currentPage(),
                'last_page'    => $employees->lastPage(),
                'per_page'     => $employees->perPage(),
                'total'        => $employees->total(),
            ],
        ]);
    }

    /**
     * GET /api/employees/all
     * Get all employees (no pagination) — for task assignment dropdown.
     */
    public function all(): JsonResponse
    {
        $employees = Employee::where('is_active', true)
            ->select('id', 'name', 'designation')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $employees,
        ]);
    }

    /**
     * POST /api/employees
     * Create a new employee.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'          => 'required|string|max:255',
            'designation'   => 'required|string|max:255',
            'email'         => 'required|email|unique:employees,email',
            'contact'       => 'required|string|max:15',
            'address'       => 'required|string',
           'pay_type' => 'required|in:monthly,Weekly,Daily,Hourly, project',
            'salary'        => 'nullable|numeric|min:0',
            'aadhar_card'   => 'nullable|string|max:14',
            'profile_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $request->only([
            'name', 'designation', 'email', 'contact', 'address', 'pay_type', 'salary', 'aadhar_card',
        ]);
        $data['created_by'] = auth()->id();

        if ($request->hasFile('profile_image')) {
            $data['profile_image'] = $request->file('profile_image')->store('employees', 'public');
        }

        $employee = Employee::create($data);

        return response()->json([
            'status'  => true,
            'message' => 'Employee created successfully',
            'data'    => $this->formatEmployee($employee),
        ], 201);
    }

    /**
     * GET /api/employees/{id}
     * Get single employee.
     */
    public function show(int $id): JsonResponse
    {
        $employee = Employee::find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found'], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => $this->formatEmployee($employee),
        ]);
    }

    /**
     * PUT /api/employees/{id}
     * Update employee.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $employee = Employee::find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'          => 'sometimes|required|string|max:255',
            'designation'   => 'sometimes|required|string|max:255',
            'email'         => 'sometimes|required|email|unique:employees,email,' . $id,
            'contact'       => 'sometimes|required|string|max:15',
            'address'       => 'sometimes|required|string',
            'pay_type'      => 'nullable|in:Monthly,Weekly,Daily,Hourly',
            'salary'        => 'nullable|numeric|min:0',
            'aadhar_card'   => 'nullable|string|max:14',
            'profile_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $request->only([
            'name', 'designation', 'email', 'contact', 'address', 'pay_type', 'salary', 'aadhar_card',
        ]);

        if ($request->hasFile('profile_image')) {
            if ($employee->profile_image) {
                Storage::disk('public')->delete($employee->profile_image);
            }
            $data['profile_image'] = $request->file('profile_image')->store('employees', 'public');
        }

        $employee->update($data);

        return response()->json([
            'status'  => true,
            'message' => 'Employee updated successfully',
            'data'    => $this->formatEmployee($employee->fresh()),
        ]);
    }

    /**
     * DELETE /api/employees/{id}
     * Soft delete employee.
     */
    public function destroy(int $id): JsonResponse
    {
        $employee = Employee::find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found'], 404);
        }

        $employee->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Employee deleted successfully',
        ]);
    }

    /**
     * PATCH /api/employees/{id}/toggle-status
     * Toggle employee active/inactive.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $employee = Employee::find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found'], 404);
        }

        $employee->update(['is_active' => !$employee->is_active]);
        $status = $employee->is_active ? 'activated' : 'deactivated';

        return response()->json([
            'status'    => true,
            'message'   => "Employee {$status} successfully",
            'is_active' => $employee->is_active,
        ]);
    }

    private function formatEmployee(Employee $emp): array
    {
        return [
            'id'            => $emp->id,
            'name'          => $emp->name,
            'designation'   => $emp->designation,
            'email'         => $emp->email,
            'contact'       => $emp->contact,
            'address'       => $emp->address,
            'pay_type'      => $emp->pay_type,
            'salary'        => $emp->salary,
            'aadhar_card'   => $emp->aadhar_card,
            'profile_image' => $emp->profile_image
                ? asset('storage/' . $emp->profile_image)
                : null,
            'is_active'     => (bool) $emp->is_active,
            'created_at'    => $emp->created_at?->toDateTimeString(),
        ];
    }
}
