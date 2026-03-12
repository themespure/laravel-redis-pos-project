

## YOUSUF SHIMUL'S CHANGE LOGs

- N+1 Query fix on 
    [ProductController] 
    - 'index' Method 
    - 'salesReport' Method
    - 'dashboard' Method

- Redis Cache implementation 
    [ProductController] 
    - 'index' Method
    - 'dashboard' Method

- Fixing Search to prevent empty search query and unnecessary database load on [ProductController], Add Validaiton on Line No : 184
- on [ProductController] Store Method , 
    - Before => Product::create($request->all())
    - After -> Product::create($validated)
    - Clear the Prior Cache

- on [OrderController] 
    - in store method , add DB::Transaction to ensures atomicity
    - Product::find($item['product_id']) makes the system slow, so I Implement 2 line cod (80, 81) to Avoid N+1 and easily get the product data on Line No : 84 - $product = $products[$item['product_id']];

    - the I use DB::rollBack(); if stock < $item['quantity']
    - I ensure Decrement stock safely
    - Then I Remove Product and Order Cache, [Ialso have to work with order cash here, I just gave a hint.]
    - I add Security and validation on filterByStatus method, add pagination and Apply Eloquest ORM to prevent Data Leak