<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashBook;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * GET /api/dashboard
     * Summary stats for the dashboard.
     */
    public function index(): JsonResponse
    {
        $totalEmployees   = Employee::where('is_active', true)->count();
        $totalProjects    = Project::where('is_active', true)->count();
        $totalTasks       = Task::count();
        $openTasks        = Task::where('status', 'Opened')->count();
        $inProgressTasks  = Task::where('status', 'In Progress')->count();
        $completedTasks   = Task::where('status', 'Completed')->count();

        $totalInvoices    = Invoice::count();
        $paidInvoices     = Invoice::where('status', 'Paid')->count();
        $pendingInvoices  = Invoice::where('status', 'Pending')->count();
        $totalRevenue     = Invoice::where('status', 'Paid')->sum('total_amount');

        $cashBalance = CashBook::sum('balance');

        $recentProjects = Project::latest()->take(5)->get(['id', 'name', 'client_name', 'type', 'deadline', 'is_active']);
        $recentTasks    = Task::with('project:id,name')->latest()->take(5)->get();

        return response()->json([
            'status' => true,
            'data'   => [
                'employees'   => [
                    'total'  => $totalEmployees,
                ],
                'projects'    => [
                    'total'  => $totalProjects,
                ],
                'tasks'       => [
                    'total'       => $totalTasks,
                    'open'        => $openTasks,
                    'in_progress' => $inProgressTasks,
                    'completed'   => $completedTasks,
                ],
                'invoices'    => [
                    'total'   => $totalInvoices,
                    'paid'    => $paidInvoices,
                    'pending' => $pendingInvoices,
                    'revenue' => (float) $totalRevenue,
                ],
                'finance'     => [
                    'cash_balance' => (float) $cashBalance,
                ],
                'recent_projects' => $recentProjects,
                'recent_tasks'    => $recentTasks->map(fn($t) => [
                    'id'      => $t->id,
                    'name'    => $t->name,
                    'project' => $t->project?->name,
                    'status'  => $t->status,
                    'end_date' => $t->end_date?->toDateString(),
                ]),
            ],
        ]);
    }
}
