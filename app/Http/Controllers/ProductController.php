<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    /* OLD CODE ==

    public function index()
    {
        $products = Product::all();

        $result = [];
        foreach ($products as $product) {
            $result[] = [
                'id'       => $product->id,
                'name'     => $product->name,
                'price'    => $product->price,
                'stock'    => $product->stock,
                'category' => $product->category->name,
            ];
        }

        return response()->json($result);
    }

    */

    // new code with eager loading tp prevent N+1 Queary problem

    public function index()
    {
        $result = Cache::remember('products_all', 60, function () {

            $products = Product::with('category')->get();
    
            return $products->map(function ($product) {
                return [
                    'id'       => $product->id,
                    'name'     => $product->name,
                    'price'    => $product->price,
                    'stock'    => $product->stock,
                    'category' => $product->category->name ?? null,
                ];
            });

        });


        return response()->json($result);
    }


    /* OLD CCode

    public function salesReport()
    {
        $orders = Order::all();

        $report = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $report[] = [
                    'order_id'     => $order->id,
                    'product_name' => $item->product->name,
                    'qty'          => $item->quantity,
                    'total'        => $item->quantity * $item->product->price,
                    'customer'     => $order->customer->name,
                ];
            }
        }

        return response()->json($report);
    }

    */


    // New Code with eager loading to prevent N+1 Query problem

    public function salesReport()
    {
        $orders = Order::with(['items.product', 'customer'])->get();

        $report = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $report[] = [
                    'order_id'     => $order->id,
                    'product_name' => $item->product->name,
                    'qty'          => $item->quantity,
                    'total'        => $item->quantity * $item->product->price,
                    'customer'     => $order->customer->name,
                ];
            }
        }

        return response()->json($report);
    }

    /* OLD Code
    

    public function dashboard()
    {
        $totalProducts = Product::all()->count();
        $totalOrders   = Order::all()->count();
        $totalRevenue  = Order::all()->sum('total_amount');
        $categories    = Category::all();

        $topProducts = Product::all()
            ->sortByDesc('sold_count')
            ->take(5)
            ->values();

        return response()->json([
            'total_products' => $totalProducts,
            'total_orders'   => $totalOrders,
            'total_revenue'  => $totalRevenue,
            'categories'     => $categories,
            'top_products'   => $topProducts,
        ]);
    }
        
    
    */

    // new code for dashboard with eager loading to prevent N+1 Query problem

    public function dashboard()
    {
        $data = Cache::remember('dashboard_data', 60, function () {

            $totalProducts = Product::count();
            $totalOrders   = Order::count();
            $totalRevenue  = Order::sum('total_amount');
            $categories    = Category::select('id','name')->get();

            $topProducts = Product::select('id', 'name', 'sold_count')
                ->orderBy('sold_count', 'desc')
                ->take(5)
                ->get(['id','name','sold_count','price']);

            return [
                'total_products' => $totalProducts,
                'total_orders'   => $totalOrders,
                'total_revenue'  => $totalRevenue,
                'categories'     => $categories,
                'top_products'   => $topProducts,
            ];
        });

        return response()->json($data);
    }


    /* OLD Code */

    /*public function search(Request $request)
    {
        $keyword  = $request->input('q');
        $products = Product::where('name', 'LIKE', '%' . $keyword . '%')
                           ->orWhere('description', 'LIKE', '%' . $keyword . '%')
                           ->get();

        return response()->json($products);
    }*/


    // new code for search with pagination

    public function search(Request $request)
    {
        $keyword = $request->input('q');


        // to prevent empty search query and unnecessary database load
        if (!$keyword) {
            return response()->json([]);
        }

        $products = Product::where('name', 'LIKE', "%{$keyword}%")
            ->orWhere('description', 'LIKE', "%{$keyword}%")
            ->select('id','name','price','stock','category_id')
            ->with('category:id,name')
            ->limit(20)
            ->get();

        return response()->json($products);
    }


    /* OLD CODE */

    /* public function store(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:255',
            'price'       => 'required|numeric|min:0',
            'stock'       => 'required|integer|min:0',
            'category_id' => 'required|exists:categories,id',
        ]);

        $product = Product::create($request->all());

        return response()->json($product, 201);
    }*/


    // New Code

    public function store(Request $request)
    {
       $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'price'       => 'required|numeric|min:0',
            'stock'       => 'required|integer|min:0',
            'category_id' => 'required|exists:categories,id',
        ]);
        
        $product = Product::create($validated);
        
        Cache::forget('products_all'); // Clear cache to reflect the new product
        Cache::forget('dashboard_data'); // Clear dashboard cache to reflect new product count


        return response()->json([
            'message' => 'Product created successfully',
            'data'    => $product
        ], 201);
    }




}
