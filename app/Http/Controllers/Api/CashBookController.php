<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashBook;
use App\Models\CashEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CashBookController extends Controller
{
    // ==================== CASH BOOKS ====================

    public function index(Request $request): JsonResponse
    {
        $query = CashBook::query();

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        $perPage = $request->get('per_page', 10);
        $books = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $totals = CashBook::selectRaw('
            SUM(cash_in) as total_cash_in,
            SUM(cash_out) as total_cash_out,
            SUM(balance) as total_balance
        ')->first();

        return response()->json([
            'status' => true,
            'data'   => $books->map(fn($b) => $this->formatBook($b)),
            'meta'   => [
                'current_page'   => $books->currentPage(),
                'last_page'      => $books->lastPage(),
                'per_page'       => $books->perPage(),
                'total'          => $books->total(),
                'total_cash_in'  => (float) ($totals->total_cash_in ?? 0),
                'total_cash_out' => (float) ($totals->total_cash_out ?? 0),
                'total_balance'  => (float) ($totals->total_balance ?? 0),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $book = CashBook::create([
            'name'        => $request->name,
            'description' => $request->description,
            'created_by'  => auth()->id(),
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Cash book created successfully',
            'data'    => $this->formatBook($book),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $book = CashBook::find($id);
        if (!$book) {
            return response()->json(['status' => false, 'message' => 'Cash book not found'], 404);
        }
        return response()->json(['status' => true, 'data' => $this->formatBook($book)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $book = CashBook::find($id);
        if (!$book) {
            return response()->json(['status' => false, 'message' => 'Cash book not found'], 404);
        }
        $book->delete();
        return response()->json(['status' => true, 'message' => 'Cash book deleted successfully']);
    }

    // ==================== CASH ENTRIES ====================

    /**
     * GET /api/cash-books/{bookId}/entries
     */
    public function entries(Request $request, int $bookId): JsonResponse
    {
        $book = CashBook::find($bookId);
        if (!$book) {
            return response()->json(['status' => false, 'message' => 'Cash book not found'], 404);
        }

        $query = CashEntry::where('cash_book_id', $bookId);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('vendor', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%")
                  ->orWhere('payment_mode', 'like', "%{$search}%")
                  ->orWhere('amount', 'like', "%{$search}%");
            });
        }

        if ($category = $request->get('category')) {
            $query->where('category', $category);
        }

        $perPage = $request->get('per_page', 10);
        $entries = $query->orderBy('date', 'desc')->orderBy('time', 'desc')->paginate($perPage);

        $balance = CashEntry::where('cash_book_id', $bookId)
            ->selectRaw("
                SUM(CASE WHEN category = 'Cash In' THEN amount ELSE 0 END) as cash_in,
                SUM(CASE WHEN category = 'Cash Out' THEN amount ELSE 0 END) as cash_out
            ")->first();

        return response()->json([
            'status' => true,
            'data'   => $entries->map(fn($e) => $this->formatEntry($e)),
            'meta'   => [
                'current_page' => $entries->currentPage(),
                'last_page'    => $entries->lastPage(),
                'per_page'     => $entries->perPage(),
                'total'        => $entries->total(),
                'cash_in'      => (float) ($balance->cash_in ?? 0),
                'cash_out'     => (float) ($balance->cash_out ?? 0),
                'balance'      => (float) (($balance->cash_in ?? 0) - ($balance->cash_out ?? 0)),
            ],
        ]);
    }

    /**
     * POST /api/cash-books/{bookId}/entries
     */
    public function addEntry(Request $request, int $bookId): JsonResponse
    {
        $book = CashBook::find($bookId);
        if (!$book) {
            return response()->json(['status' => false, 'message' => 'Cash book not found'], 404);
        }

        $validator = Validator::make($request->all(), [
            'date'         => 'required|date',
            'time'         => 'required',
            'vendor'       => 'nullable|string|max:255',
            'payment_mode' => 'required|in:UPI,NetBanking,Cash,Cheque',
            'category'     => 'required|in:Cash In,Cash Out',
            'amount'       => 'required|numeric|min:0.01',
            'note'         => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::transaction(function () use ($request, $bookId, $book, &$entry) {
            $entry = CashEntry::create([
                'cash_book_id' => $bookId,
                'date'         => $request->date,
                'time'         => $request->time,
                'vendor'       => $request->vendor,
                'payment_mode' => $request->payment_mode,
                'category'     => $request->category,
                'amount'       => $request->amount,
                'note'         => $request->note,
                'created_by'   => auth()->id(),
            ]);

            // Update book totals
            if ($request->category === 'Cash In') {
                $book->increment('cash_in', $request->amount);
            } else {
                $book->increment('cash_out', $request->amount);
            }
            $book->balance = $book->cash_in - $book->cash_out;
            $book->save();
        });

        return response()->json([
            'status'  => true,
            'message' => 'Cash entry added successfully',
            'data'    => $this->formatEntry($entry),
        ], 201);
    }

    /**
     * DELETE /api/cash-books/{bookId}/entries/{entryId}
     */
    public function deleteEntry(int $bookId, int $entryId): JsonResponse
    {
        $entry = CashEntry::where('cash_book_id', $bookId)->where('id', $entryId)->first();

        if (!$entry) {
            return response()->json(['status' => false, 'message' => 'Entry not found'], 404);
        }

        DB::transaction(function () use ($entry, $bookId) {
            $book = CashBook::find($bookId);
            if ($book) {
                if ($entry->category === 'Cash In') {
                    $book->decrement('cash_in', $entry->amount);
                } else {
                    $book->decrement('cash_out', $entry->amount);
                }
                $book->balance = $book->cash_in - $book->cash_out;
                $book->save();
            }
            $entry->delete();
        });

        return response()->json(['status' => true, 'message' => 'Entry deleted successfully']);
    }

    private function formatBook(CashBook $b): array
    {
        return [
            'id'          => $b->id,
            'name'        => $b->name,
            'description' => $b->description,
            'cash_in'     => (float) $b->cash_in,
            'cash_out'    => (float) $b->cash_out,
            'balance'     => (float) $b->balance,
            'created_at'  => $b->created_at?->toDateString(),
        ];
    }

    private function formatEntry(CashEntry $e): array
    {
        return [
            'id'           => $e->id,
            'cash_book_id' => $e->cash_book_id,
            'date'         => $e->date instanceof \Carbon\Carbon
                ? $e->date->toDateString()
                : $e->date,
            'time'         => $e->time,
            'vendor'       => $e->vendor,
            'payment_mode' => $e->payment_mode,
            'category'     => $e->category,
            'amount'       => (float) $e->amount,
            'note'         => $e->note,
            'created_at'   => $e->created_at?->toDateTimeString(),
        ];
    }
}
