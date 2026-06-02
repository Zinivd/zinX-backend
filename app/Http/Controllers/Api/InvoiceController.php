<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with('items');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_id', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhere('receipt_no', 'like', "%{$search}%");
            });
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        $perPage = $request->get('per_page', 10);
        $invoices = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'status' => true,
            'data'   => $invoices->map(fn($i) => $this->formatInvoice($i)),
            'meta'   => [
                'current_page' => $invoices->currentPage(),
                'last_page'    => $invoices->lastPage(),
                'per_page'     => $invoices->perPage(),
                'total'        => $invoices->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'customer_name'    => 'required|string|max:255',
            'customer_email'   => 'nullable|email',
            'customer_phone'   => 'nullable|string|max:15',
            'customer_address' => 'nullable|string',
            'customer_gst'     => 'nullable|string|max:20',
            'invoice_date'     => 'required|date',
            'due_date'         => 'nullable|date',
            'tax_percent'      => 'nullable|numeric|min:0|max:100',
            'discount'         => 'nullable|numeric|min:0',
            'status'           => 'nullable|in:Paid,Pending,Cancelled',
            'notes'            => 'nullable|string',
            'project_id'       => 'nullable|exists:projects,id',
            'items'            => 'required|array|min:1',
            'items.*.description' => 'required|string',
            'items.*.quantity'    => 'required|integer|min:1',
            'items.*.rate'        => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $invoice = null;

        DB::transaction(function () use ($request, &$invoice) {
            // Calculate totals
            $subTotal = collect($request->items)->sum(fn($item) => $item['quantity'] * $item['rate']);
            $taxAmount = $subTotal * (($request->tax_percent ?? 0) / 100);
            $discount = $request->discount ?? 0;
            $total = $subTotal + $taxAmount - $discount;

            // Generate invoice ID
            $lastInvoice = Invoice::orderBy('id', 'desc')->lockForUpdate()->first();
            $nextNum = $lastInvoice
                ? ((int) preg_replace('/\D/', '', $lastInvoice->invoice_id)) + 1
                : 1;
            $invoiceId = 'INV-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
            $receiptNo = 'RCP-' . str_pad($nextNum + 100, 3, '0', STR_PAD_LEFT);

            $invoice = Invoice::create([
                'invoice_id'       => $invoiceId,
                'receipt_no'       => $receiptNo,
                'customer_name'    => $request->customer_name,
                'customer_email'   => $request->customer_email,
                'customer_phone'   => $request->customer_phone,
                'customer_address' => $request->customer_address,
                'customer_gst'     => $request->customer_gst,
                'invoice_date'     => $request->invoice_date,
                'due_date'         => $request->due_date,
                'sub_total'        => $subTotal,
                'tax_percent'      => $request->tax_percent ?? 0,
                'tax_amount'       => $taxAmount,
                'discount'         => $discount,
                'total_amount'     => $total,
                'status'           => $request->status ?? 'Pending',
                'notes'            => $request->notes,
                'project_id'       => $request->project_id,
                'created_by'       => auth()->id(),
            ]);

            foreach ($request->items as $item) {
                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity'    => $item['quantity'],
                    'rate'        => $item['rate'],
                    'amount'      => $item['quantity'] * $item['rate'],
                ]);
            }

            $invoice->load('items');
        });

        return response()->json([
            'status'  => true,
            'message' => 'Invoice created successfully',
            'data'    => $this->formatInvoice($invoice),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $invoice = Invoice::with('items')->find($id);
        if (!$invoice) {
            return response()->json(['status' => false, 'message' => 'Invoice not found'], 404);
        }
        return response()->json(['status' => true, 'data' => $this->formatInvoice($invoice)]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $invoice = Invoice::find($id);
        if (!$invoice) {
            return response()->json(['status' => false, 'message' => 'Invoice not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:Paid,Pending,Cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $invoice->update(['status' => $request->status]);

        return response()->json([
            'status'  => true,
            'message' => 'Invoice status updated',
            'data'    => $this->formatInvoice($invoice->fresh('items')),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $invoice = Invoice::find($id);
        if (!$invoice) {
            return response()->json(['status' => false, 'message' => 'Invoice not found'], 404);
        }
        $invoice->delete();
        return response()->json(['status' => true, 'message' => 'Invoice deleted successfully']);
    }

    private function formatInvoice(Invoice $i): array
    {
        return [
            'id'               => $i->id,
            'invoice_id'       => $i->invoice_id,
            'receipt_no'       => $i->receipt_no,
            'customer_name'    => $i->customer_name,
            'customer_email'   => $i->customer_email,
            'customer_phone'   => $i->customer_phone,
            'customer_address' => $i->customer_address,
            'customer_gst'     => $i->customer_gst,
            'invoice_date'     => $i->invoice_date instanceof \Carbon\Carbon
                ? $i->invoice_date->toDateString() : $i->invoice_date,
            'due_date'         => $i->due_date instanceof \Carbon\Carbon
                ? $i->due_date->toDateString() : $i->due_date,
            'sub_total'        => (float) $i->sub_total,
            'tax_percent'      => (float) $i->tax_percent,
            'tax_amount'       => (float) $i->tax_amount,
            'discount'         => (float) $i->discount,
            'total_amount'     => (float) $i->total_amount,
            'status'           => $i->status,
            'notes'            => $i->notes,
            'project_id'       => $i->project_id,
            'items'            => $i->items ? $i->items->map(fn($item) => [
                'id'          => $item->id,
                'description' => $item->description,
                'quantity'    => $item->quantity,
                'rate'        => (float) $item->rate,
                'amount'      => (float) $item->amount,
            ])->toArray() : [],
            'created_at'       => $i->created_at?->toDateTimeString(),
        ];
    }
}
