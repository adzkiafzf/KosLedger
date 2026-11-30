<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\CashTransaction;
use App\Models\Occupancy;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function admin()
    {
        [$total, $occupied, $available] = [
            Room::count(),
            Room::where('status', 'occupied')->count(),
            Room::where('status', 'available')->count(),
        ];

        return response()->json(['data' => [
            'total_rooms'        => $total,
            'occupied_rooms'     => $occupied,
            'available_rooms'    => $available,
            'active_tenants'     => User::where('role', 'anggota')->where('is_active', true)->count(),
            'active_occupancies' => Occupancy::where('status', 'active')->count(),
        ]]);
    }

    public function treasurer()
    {
        $kas = CashTransaction::selectRaw(
            'SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as income,
             SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as expense',
            ['income', 'expense']
        )->first();

        $bills = Bill::selectRaw(
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cnt,
             SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) as amt',
            ['unpaid', 'unpaid']
        )->first();

        return response()->json(['data' => [
            'total_income'        => (int) $kas->income,
            'total_expense'       => (int) $kas->expense,
            'balance'             => (int) $kas->income - (int) $kas->expense,
            'unpaid_bills'        => (int) $bills->cnt,
            'unpaid_amount'       => (int) $bills->amt,
            'recent_transactions' => CashTransaction::latest('trx_date')->limit(5)->get(),
        ]]);
    }

    public function member(Request $request)
    {
        $user = $request->user();
        $bills = Bill::whereHas('occupancy', fn($q) => $q->where('user_id', $user->id))
            ->with('items')
            ->latest()
            ->limit(5)
            ->get();

        $unpaid = $bills->where('status', 'unpaid');

        return response()->json(['data' => [
            'unpaid_bills'    => $unpaid->count(),
            'nearest_due'     => $unpaid->sortBy('due_date')->first()?->due_date,
            'recent_bills'    => $bills,
            'linked_telegram' => !is_null($user->telegram_chat_id),
        ]]);
    }

    public function owner()
    {
        $kas = CashTransaction::selectRaw(
            'SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as income,
             SUM(CASE WHEN type = ? THEN amount ELSE 0 END) as expense',
            ['income', 'expense']
        )->first();

        return response()->json(['data' => [
            'total_rooms'    => Room::count(),
            'occupied_rooms' => Room::where('status', 'occupied')->count(),
            'active_tenants' => User::where('role', 'anggota')->where('is_active', true)->count(),
            'total_income'   => (int) $kas->income,
            'total_expense'  => (int) $kas->expense,
            'balance'        => (int) $kas->income - (int) $kas->expense,
            'unpaid_amount'  => Bill::where('status', 'unpaid')->sum('total_amount'),
        ]]);
    }
}
