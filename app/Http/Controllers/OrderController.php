<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class OrderController extends Controller
{

    // OLD CODE 

    /*public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'items'       => 'required|array',
        ]);

        $totalAmount = 0;

        $order = Order::create([
            'customer_id'  => $request->customer_id,
            'total_amount' => 0,
            'status'       => 'pending',
        ]);

        foreach ($request->items as $item) {
            $product = Product::find($item['product_id']);

            if (!$product || $product->stock < $item['quantity']) {
                return response()->json(['error' => 'Product unavailable'], 422);
            }

            OrderItem::create([
                'order_id'   => $order->id,
                'product_id' => $item['product_id'],
                'quantity'   => $item['quantity'],
                'unit_price' => $product->price,
            ]);

            $product->decrement('stock', $item['quantity']);

            $totalAmount += $product->price * $item['quantity'];
        }

        $order->update(['total_amount' => $totalAmount]);

        return response()->json($order, 201);
    }*/

    // NEW CODE with transaction to ensure data integrity

    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'items'       => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        $totalAmount = 0;

        DB::beginTransaction();

        try {

            $order = Order::create([
                'customer_id'  => $request->customer_id,
                'total_amount' => 0,
                'status'       => 'pending',
            ]);

            // Get all products at once to avoid N+1
            $productIds = collect($request->items)->pluck('product_id');
            $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

            foreach ($request->items as $item) {
                $product = $products[$item['product_id']];

                if ($product->stock < $item['quantity']) {
                    DB::rollBack();
                    return response()->json(['error' => "Product {$product->name} unavailable"], 422);
                }

                OrderItem::create([
                    'order_id'   => $order->id,
                    'product_id' => $item['product_id'],
                    'quantity'   => $item['quantity'],
                    'unit_price' => $product->price,
                ]);

                // Decrement stock safely
                $product->decrement('stock', $item['quantity']);

                $totalAmount += $product->price * $item['quantity'];
            }

            $order->update(['total_amount' => $totalAmount]);
            Cache::forget('products_all'); // Clear cache to reflect stock changes
            Cache::forget('dashboard_data'); // Clear dashboard cache to reflect sales changes

            DB::commit();
            return response()->json($order, 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Order creation failed', 'message' => $e->getMessage()], 500);
        }
    }




    // OLD CODE

    /*public function index()
    {
        $orders = Order::all();

        $data = [];
        foreach ($orders as $order) {
            $data[] = [
                'id'          => $order->id,
                'customer'    => $order->customer->name,
                'total'       => $order->total_amount,
                'status'      => $order->status,
                'items_count' => $order->items->count(),
                'created_at'  => $order->created_at,
            ];
        }

        return response()->json($data);
    }*/

    // NEW CODE with eager loading to prevent N+1 Query problem

    public function index()
    {
        $orders = Order::with(['customer','items'])->get();

        $data = $orders->map(function ($order) {
            return [
                'id'          => $order->id,
                'customer'    => $order->customer->name ?? null,
                'total'       => $order->total_amount,
                'status'      => $order->status,
                'items_count' => $order->items->count(),
                'created_at'  => $order->created_at,
            ];
        });

        return response()->json($data);
    }

    // OLD CODE

    /*public function filterByStatus(Request $request)
    {
        $status = $request->input('status');

        $orders = DB::select("SELECT * FROM orders WHERE status = '$status'");

        return response()->json($orders);
    }*/

    // NEW CODE with Eloquent ORM
    public function filterByStatus(Request $request)
    {
        $request->validate([
            'status' => 'required|string'
        ]);

        // Default 10 per page, can pass ?per_page=20 in query
        $perPage = $request->input('per_page', 10);

        $orders = Order::where('status', $request->status)
        ->latest()
        ->paginate($perPage);

        return response()->json($orders);
    }
}
