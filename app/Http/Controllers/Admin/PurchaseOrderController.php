<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\GeneralSetting;
use App\Models\Brand;
use App\Models\Country;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\DeliveryLocation;
use App\Models\WarehouseStock;
use App\Models\ShopStock;

use Auth;
use Session;
use Helper;
use Hash;
use DB;
use Dompdf\Dompdf;
use Dompdf\Options;
class PurchaseOrderController extends Controller
{
    public function __construct()
    {        
        $this->data = array(
            'title'             => 'Purchase Order',
            'controller'        => 'PurchaseOrderController',
            'controller_route'  => 'purchase-orders',
            'primary_key'       => 'id',
        );
    }
    /* list */
        public function list(){
            $data['module']                 = $this->data;
            $title                          = $this->data['title'].' List';
            $page_name                      = 'purchase-order.list';
            $data['rows']                   = PurchaseOrder::where('status', '!=', 3)->orderBy('id', 'DESC')->get();
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* list */
    public function email(Request $request, $id)
    {
        $orderId = Helper::decoded($id);
        abort_unless(ctype_digit($orderId), 404);
        $order = PurchaseOrder::where('status', '!=', 3)->findOrFail($orderId);

        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'email' => 'required|email:rfc|max:254',
                'cc' => 'nullable|email:rfc|max:254',
                'subject' => 'required|string|max:255|not_regex:/[\r\n]/',
                'message' => 'required|string|max:10000',
            ]);

            try {
                $attachment = $order->invoice_file
                    ? public_path('uploads/purchase-order/'.basename($order->invoice_file))
                    : null;
                if (!$attachment || !is_file($attachment) || !is_readable($attachment) || filesize($attachment) === 0) {
                    $attachment = $this->generatePurchaseOrderPdf($order->id);
                }

                if (!$this->sendMail(
                    $validated['email'],
                    $validated['subject'],
                    nl2br(e($validated['message'])),
                    $attachment,
                    $validated['cc'] ?? ''
                )) {
                    throw new \RuntimeException('Purchase order email transport failed.');
                }
            } catch (\Exception $exception) {
                report($exception);
                return redirect()->back()->withInput()
                    ->with('error_message', 'The purchase order email could not be sent. Please try again.');
            }

            return redirect('admin/purchase-orders/list')->with('success_message', 'Purchase order email sent.');
        }

        $template = (string) GeneralSetting::whereKey(1)->value('email_template_contactus');
        $template = preg_replace('/<br\s*\/?\s*>|<\/p>/i', "\n", $template);
        $message = trim(html_entity_decode(strip_tags($template), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $this->admin_after_login_layout('Email Purchase Order', 'purchase-order.email', [
            'module' => $this->data,
            'order' => $order,
            'email' => Supplier::whereKey($order->supplier_id)->value('email'),
            'message' => $message,
        ]);
    }

    /* add */
        public function add(Request $request){
            $data['module']           = $this->data;
            if($request->isMethod('post')){
                $postData = $request->all();
                $rules = [
                    'order_date'                        => 'required',
                    'delivery_id'                       => 'required|integer',
                    'supplier_id'                       => 'required',
                    'currency_symbol'                   => 'required|string|max:3',
                ];
                if($this->validate($request, $rules)){
                    $getDeliveryLocation = DeliveryLocation::select('id', 'name', 'address', 'phone')
                        ->where('status', 1)->find($postData['delivery_id']);
                    if (!$getDeliveryLocation) {
                        return redirect()->back()->withInput()
                            ->withErrors(['delivery_id' => 'Select an active delivery location.']);
                    }

                    if(!$this->itemsBelongToSupplier($postData['item_id'] ?? [], $postData['supplier_id'])){
                        return redirect()->back()->withInput()->with('error_message', 'Only products from the selected supplier can be added to this purchase order !!!');
                    }

                    /* purchase order no generate */
                        $getLastOrder = PurchaseOrder::orderBy('id', 'DESC')->first();                       
                        if($getLastOrder){
                            $sl_no              = $getLastOrder->sl_no;
                            $next_sl_no         = $sl_no + 1;
                            $next_sl_no_string  = str_pad($next_sl_no, 5, 0, STR_PAD_LEFT);
                            $po_no              = 'PO' . $next_sl_no_string;
                        } else {
                            $next_sl_no         = 1;
                            $next_sl_no_string  = str_pad($next_sl_no, 5, 0, STR_PAD_LEFT);
                            $po_no              = 'PO' . $next_sl_no_string;
                        }
                    /* purchase order no generate */

                    $getSupplier              = Supplier::select('id', 'name', 'phone', 'b_street_address1', 'b_street_address2', 'b_city', 'b_state', 'b_postcode', 'b_country')->where('id', '=', $postData['supplier_id'])->first();

                    $fields = [
                        'sl_no'                         => $next_sl_no,
                        'po_no'                         => $po_no,
                        'supplier_id'                   => $postData['supplier_id'],
                        'supplier_name'                 => (($getSupplier)?$getSupplier->name:''),
                        'supplier_phone'                => (($getSupplier)?$getSupplier->phone:''),
                        'supplier_address'              => (($getSupplier)?$getSupplier->b_street_address1 . ' ' . $getSupplier->b_street_address2 . ' ' . $getSupplier->b_city . ' ' . $getSupplier->b_state . ' ' . $getSupplier->b_postcode . ' ' . $getSupplier->b_country:''),
                        's_street_address1'             => '',
                        's_street_address2'             => '',
                        's_city'                        => '',
                        's_state'                       => '',
                        's_postcode'                    => '',
                        's_country'                     => '',
                        'delivery_id'                   => $getDeliveryLocation->id,
                        'delivery_name'                 => $getDeliveryLocation->name,
                        'delivery_phone'                => $getDeliveryLocation->phone,
                        'delivery_address'              => $getDeliveryLocation->address,
                        'order_date'                    => $postData['order_date'],
                        'order_time'                    => date('Y-m-d'),
                        'currency_symbol'               => $this->normalizeCurrencySymbol($postData['currency_symbol'] ?? '$'),
                        'total_lines'                   => ($postData['total_lines'] ?? 0),
                        'total_quantity'                => ($postData['total_quantity'] ?? 0),
                        'subtotal'                      => ($postData['subtotal'] ?? 0),
                        'tax_total'                     => ($postData['tax_total'] ?? 0),
                        'total_inc_tax'                 => ($postData['total_inc_tax_val'] ?? 0),
                        'note'                          => ($postData['note'] ?? ''),
                        'status'                        => $postData['status'],
                    ];
                    // Helper::pr($fields);
                    $purchase_order_id = PurchaseOrder::insertGetId($fields);
                    if(isset($postData['item_id']) && is_array($postData['item_id']) && count($postData['item_id']) > 0){
                        $this->insertPurchaseOrderItems($purchase_order_id, $postData);
                        $this->generatePurchaseOrderPdf($purchase_order_id);
                        return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('success_message', 'Puchase order created successfully !!!');
                    }
                    return redirect("admin/" . $this->data['controller_route'] . "/edit/" . Helper::encoded($purchase_order_id))->with('success_message', '');
                } else {
                    return redirect()->back()->with('error_message', 'All Fields Required !!!');
                }
            }
            $selectedSupplierId            = $this->parseSupplierId($request->query('supplier_id', ''));
            $prefillProductIds             = $this->parseSelectedProductIds($request->query('product_ids', ''));
            $prefillItems                  = collect();
            $prefillSupplierId             = '';
            if(!empty($prefillProductIds)){
                $prefillItems = Product::whereIn('id', $prefillProductIds)->where('status', '=', 1)->get();
                $supplierIds = $prefillItems->pluck('supplier_id')->filter()->unique()->values();
                if(count($prefillItems) <= 0){
                    return redirect("admin/products/list")->with('error_message', 'Selected products were not found !!!');
                }
                if(count($supplierIds) != 1){
                    return redirect("admin/products/list")->with('error_message', 'Please select products from one supplier only !!!');
                }
                $prefillSupplierId = $supplierIds[0];
                $selectedSupplierId = $prefillSupplierId;
            }
            $data['module']                 = $this->data;
            $title                          = $this->data['title'].' Add';
            $page_name                      = 'purchase-order.add-edit';
            $data['row']                    = [];
            $data['suppliers']              = Supplier::select('id', 'name', 'supplier_code', 'phone')->where('status', '=', 1)->orderBy('name', 'ASC')->get();
            $data['deliveryLocations']      = DeliveryLocation::select('id', 'name', 'address', 'phone')->where('status', '=', 1)->orderBy('name', 'ASC')->get();
            $data['items']                  = collect();
            if($selectedSupplierId != ''){
                $data['items']              = $this->supplierItems($selectedSupplierId);
            }
            $data['supplierProducts']       = collect();
            if($selectedSupplierId != '' && count($prefillItems) <= 0){
                $data['supplierProducts']   = Product::select(
                                                    'id',
                                                    'name',
                                                    'sku',
                                                    'barcode',
                                                    'supplier_sku',
                                                    'supplier_product_name',
                                                    'cost_price_ex_tax',
                                                    'cost_price_tax',
                                                    'shop_stock',
                                                    'warehouse_stock'
                                                )
                                                ->where('status', '=', 1)
                                                ->where('supplier_id', '=', $selectedSupplierId)
                                                ->orderBy('name', 'ASC')
                                                ->get();
            }
            $data['prefillItems']           = $prefillItems;
            $data['prefillSupplierId']      = $prefillSupplierId;
            $data['selectedSupplierId']     = $selectedSupplierId;
            $data['currencySymbol']         = $this->normalizeCurrencySymbol($request->query('currency_symbol', '$'));
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* add */
    /* edit */
        public function edit(Request $request, $id){
            $data['module']                 = $this->data;
            $id                             = Helper::decoded($id);
            $title                          = $this->data['title'].' Update';
            $page_name                      = 'purchase-order.add-edit';
            $data['id']                     = $id;
            $data['row']                    = PurchaseOrder::where($this->data['primary_key'], '=', $id)->first();
            if(!$data['row']){
                return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('error_message', 'Purchase order not found !!!');
            }
            if($this->purchaseOrderHasReceivedStock($data['row'])){
                return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('error_message', 'This purchase order is closed and can no longer be edited !!!');
            }
            $data['suppliers']              = Supplier::select('id', 'name', 'supplier_code', 'phone')->where('status', '=', 1)->orderBy('name', 'ASC')->get();
            $data['deliveryLocations']      = DeliveryLocation::select('id', 'name', 'address', 'phone')->where('status', '=', 1)->orderBy('name', 'ASC')->get();
            $supplier_id                    = $data['row']->supplier_id;
            $data['items']                  = $this->supplierItems($supplier_id);
            $data['couns']                  = Country::select('country', 'currency_name', 'currency_code')->where('status', '=', 1)->orderBy('country', 'ASC')->get();

            if($request->isMethod('post')){
                $postData = $request->all();
                // Helper::pr($postData);
                $rules = [
                    'order_date'                        => 'required',
                    'delivery_id'                       => 'required',
                    'supplier_id'                       => 'required',
                    'total_lines'                       => 'required',
                    'total_quantity'                    => 'required',
                    'subtotal'                          => 'required',
                    'tax_total'                         => 'required',
                    'total_inc_tax_val'                 => 'required',
                    'currency_symbol'                   => 'required|string|max:3',
                ];
                if($this->validate($request, $rules)){
                    if(!$this->itemsBelongToSupplier($postData['item_id'] ?? [], $postData['supplier_id'])){
                        return redirect()->back()->withInput()->with('error_message', 'Only products from the selected supplier can be added to this purchase order !!!');
                    }

                    $getSupplier              = Supplier::select('id', 'name', 'phone', 'b_street_address1', 'b_street_address2', 'b_city', 'b_state', 'b_postcode', 'b_country')->where('id', '=', $postData['supplier_id'])->first();
                    $getDeliveryLocation      = DeliveryLocation::select('id', 'name', 'address', 'phone')->where('id', '=', $postData['delivery_id'])->first();

                    $fields = [
                        'supplier_id'                   => $postData['supplier_id'],
                        'supplier_name'                 => (($getSupplier)?$getSupplier->name:''),
                        'supplier_phone'                => (($getSupplier)?$getSupplier->phone:''),
                        'supplier_address'              => (($getSupplier)?$getSupplier->b_street_address1 . ' ' . $getSupplier->b_street_address2 . ' ' . $getSupplier->b_city . ' ' . $getSupplier->b_state . ' ' . $getSupplier->b_postcode . ' ' . $getSupplier->b_country:''),
                        's_street_address1'             => $request->input('s_street_address1', $data['row']->s_street_address1),
                        's_street_address2'             => $request->input('s_street_address2', $data['row']->s_street_address2),
                        's_city'                        => $request->input('s_city', $data['row']->s_city),
                        's_state'                       => $request->input('s_state', $data['row']->s_state),
                        's_postcode'                    => $request->input('s_postcode', $data['row']->s_postcode),
                        's_country'                     => $request->input('s_country', $data['row']->s_country),
                        'delivery_id'                   => $postData['delivery_id'],
                        'delivery_name'                 => (($getDeliveryLocation)?$getDeliveryLocation->name:''),
                        'delivery_phone'                => (($getDeliveryLocation)?$getDeliveryLocation->phone:''),
                        'delivery_address'              => (($getDeliveryLocation)?$getDeliveryLocation->address:''),
                        'order_date'                    => $postData['order_date'],
                        'order_time'                    => date('Y-m-d'),
                        'currency_symbol'               => $this->normalizeCurrencySymbol($postData['currency_symbol'] ?? '$'),
                        'status'                        => $postData['status'],
                        'total_lines'                   => $postData['total_lines'],
                        'total_quantity'                => $postData['total_quantity'],
                        'subtotal'                      => $postData['subtotal'],
                        'tax_total'                     => $postData['tax_total'],
                        'total_inc_tax'                 => $postData['total_inc_tax_val'],
                        'note'                          => $postData['note'],
                    ];
                    // Helper::pr($fields);
                    PurchaseOrder::where('id', '=', $id)->update($fields);
                    $purchase_order_id = $id;

                    PurchaseOrderItem::where('purchase_order_id', '=', $id)->delete();
                    if(isset($postData['item_id']) && is_array($postData['item_id']) && count($postData['item_id']) > 0){
                        $this->insertPurchaseOrderItems($purchase_order_id, $postData);
                    }
                    
                    $this->generatePurchaseOrderPdf($purchase_order_id);

                    return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('success_message', 'Puchase order saved successfully !!!');
                } else {
                    return redirect()->back()->with('error_message', 'All Fields Required !!!');
                }
            }
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* edit */
    public function getSupplierItems(Request $request)
    {
        $supplierId = $this->parseSupplierId($request->query('supplier_id', ''));

        if($supplierId === ''){
            return response()->json([]);
        }

        return response()->json($this->supplierItems($supplierId));
    }
    public function getItemInfo(Request $request)
    {
        $supplierId = $this->parseSupplierId($request->query('supplier_id', ''));
        if($supplierId === ''){
            return response()->json([], 422);
        }

        $item = Product::where('id', '=', $request->item_id)
                        ->where('supplier_id', '=', $supplierId)
                        ->where('status', '=', 1)
                        ->first();

        if (!$item) {
            return response()->json([], 404);
        }

        $taxAmount = ($item->cost_price_ex_tax * $item->cost_price_tax) / 100;
        $totalIncTax = $item->cost_price_ex_tax + $taxAmount;

        return response()->json([
            'supplier_sku'   => (($item->supplier_sku != '')?$item->supplier_sku:$item->sku),
            'merchant_sku'   => $item->sku,
            'name'           => (($item->supplier_product_name != '')?$item->supplier_product_name:$item->name),
            'cost_price'     => $item->cost_price_ex_tax,
            'tax_percent'    => $item->cost_price_tax,
            'tax_amount'     => $taxAmount,
            'total_inc_tax'  => $totalIncTax,
        ]);
    }
    public function receive(Request $request, $id){
        $data['module']                 = $this->data;
        $id                             = Helper::decoded($id);
        $data['row']                    = PurchaseOrder::where($this->data['primary_key'], '=', $id)->first();
        if(!$data['row']){
            return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('error_message', 'Purchase order not found !!!');
        }

        $stockAlreadyReceived = $this->purchaseOrderHasReceivedStock($data['row']);
        if($request->isMethod('post')){
            if($stockAlreadyReceived){
                return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('error_message', 'Stock has already been received for this purchase order !!!');
            }

            $postData = $request->all();
            $validator = Validator::make($postData, [
                'receive_date'          => 'required|date',
                'delivery_cost'         => 'required|numeric|min:0',
                'qty'                   => 'required|array',
                'qty.*'                 => 'required|integer|min:1',
                'base_cost_price'       => 'required|array',
                'base_cost_price.*'     => 'required|numeric|min:0',
            ]);
            if($validator->fails()){
                return redirect()->back()->withInput()->with('error_message', implode('<br>', $validator->errors()->all()));
            }

            $qtys               = $postData['qty'];
            $baseCostPrices     = $postData['base_cost_price'];
            $deliveryCost       = (float)$postData['delivery_cost'];
            $receiveDate        = Carbon::parse($postData['receive_date'])->format('Y-m-d');
            $errors             = [];
            $receiveRows        = [];
            $totalQty           = 0;
            $poItems            = PurchaseOrderItem::where('purchase_order_id', '=', $id)->orderBy('id', 'ASC')->get();

            if($poItems->isEmpty()){
                $errors[] = 'This purchase order does not contain any items';
            }
            foreach($poItems as $poItem){
                $poItemId       = $poItem->id;
                $qty            = (int)($qtys[$poItemId] ?? 0);
                $baseCostPrice  = (float)($baseCostPrices[$poItemId] ?? -1);

                if(!Product::where('id', '=', $poItem->item_id)
                            ->where('supplier_id', '=', $data['row']->supplier_id)
                            ->where('status', '!=', 3)
                            ->exists()){
                    $errors[] = $poItem->item_name.' product was not found';
                }
                if($qty <= 0){
                    $errors[] = $poItem->item_name.' quantity must be greater than zero';
                }
                if($baseCostPrice < 0){
                    $errors[] = $poItem->item_name.' cost price can not be negative';
                }

                $receiveRows[] = [
                    'po_item'           => $poItem,
                    'product_id'        => (int)$poItem->item_id,
                    'qty'               => $qty,
                    'base_cost_price'   => $baseCostPrice,
                ];
                $totalQty += $qty;
            }

            if($totalQty <= 0){
                $errors[] = 'Total received quantity must be greater than zero';
            }
            if(!empty($errors)){
                return redirect()->back()->withInput()->with('error_message', implode('<br>', $errors));
            }

            $deliveryCostPerUnit = ($deliveryCost / $totalQty);
            try {
                DB::transaction(function() use ($id, $receiveRows, $deliveryCost, $deliveryCostPerUnit, $receiveDate) {
                    $purchaseOrder = PurchaseOrder::where('id', '=', $id)->lockForUpdate()->first();
                    if(!$purchaseOrder || $this->purchaseOrderHasReceivedStock($purchaseOrder)){
                        throw new \LogicException('Stock has already been received for this purchase order.');
                    }

                    $subtotal = 0;
                    $taxTotal = 0;
                    $totalQty = 0;
                    $totalLines = 0;

                    foreach($receiveRows as $receiveRow){
                        $product = Product::where('id', '=', $receiveRow['product_id'])
                                            ->where('supplier_id', '=', $purchaseOrder->supplier_id)
                                            ->where('status', '!=', 3)
                                            ->lockForUpdate()
                                            ->first();
                        if(!$product){
                            throw new \LogicException('A purchase order product is no longer available.');
                        }

                        $poItem         = $receiveRow['po_item'];
                        $qty            = $receiveRow['qty'];
                        $landedCost     = round($receiveRow['base_cost_price'] + $deliveryCostPerUnit, 2);
                        $taxPercent     = (float)$poItem->tax_percent;
                        $rowSubtotal    = ($qty * $landedCost);
                        $rowTax         = (($rowSubtotal * $taxPercent) / 100);
                        $rowTotal       = ($rowSubtotal + $rowTax);
                        $landedTax      = (($landedCost * $taxPercent) / 100);
                        $landedIncTax   = ($landedCost + $landedTax);
                        $note           = 'Received from PO '.$purchaseOrder->po_no;

                        PurchaseOrderItem::where('id', '=', $poItem->id)->update([
                            'item_id'       => $product->id,
                            'supplier_sku'  => (($product->supplier_sku != '')?$product->supplier_sku:$product->sku),
                            'merchant_sku'  => $product->sku,
                            'item_name'     => (($product->supplier_product_name != '')?$product->supplier_product_name:$product->name),
                            'qty'           => $qty,
                            'cost_price'    => $landedCost,
                            'tax_percent'   => $taxPercent,
                            'tax_amount'    => $rowTax,
                            'total_inc_tax' => $rowTotal,
                        ]);

                        $warehouseOpening = (int)$product->warehouse_stock;
                        $warehouseClosing = ($warehouseOpening + $qty);
                        WarehouseStock::insert([
                            'txn_type'      => 'IN',
                            'stock_date'    => $receiveDate,
                            'product_id'    => $product->id,
                            'opening_qty'   => $warehouseOpening,
                            'txn_qty'       => $qty,
                            'closing_qty'   => $warehouseClosing,
                            'note'          => $note,
                            'po_id'         => $id,
                        ]);

                        $product->warehouse_stock      = $warehouseClosing;
                        $product->cost_price_ex_tax     = $landedCost;
                        $product->cost_price_tax        = $taxPercent;
                        $product->cost_price_inc_tax    = $landedIncTax;
                        $product->save();

                        $totalLines++;
                        $totalQty += $qty;
                        $subtotal += $rowSubtotal;
                        $taxTotal += $rowTax;
                    }

                    $currencySymbol = $this->normalizeCurrencySymbol($purchaseOrder->currency_symbol ?? '$');
                    $note = trim((string)$purchaseOrder->note);
                    $deliveryNote = 'Delivery cost ex GST: '.$currencySymbol.number_format($deliveryCost, 2, '.', '');
                    $note = (($note != '')?$note."\n":'').$deliveryNote;
                    PurchaseOrder::where('id', '=', $id)->update([
                        'total_lines'       => $totalLines,
                        'total_quantity'    => $totalQty,
                        'subtotal'          => $subtotal,
                        'tax_total'         => $taxTotal,
                        'total_inc_tax'     => ($subtotal + $taxTotal),
                        'delivery_cost'     => $deliveryCost,
                        'received_at'       => now(),
                        'note'              => $note,
                        'status'            => 2,
                    ]);
                });
            } catch(\LogicException $e) {
                return redirect()->back()->withInput()->with('error_message', $e->getMessage());
            }

            $this->generatePurchaseOrderPdf($id);
            return redirect("admin/" . $this->data['controller_route'] . "/list/")->with('success_message', 'Purchase order stock received successfully !!!');
        }

        $title                          = 'Receive Goods : ' . $data['row']->po_no;
        $page_name                      = 'purchase-order.receive';
        $data['poItems']                = PurchaseOrderItem::where('purchase_order_id', '=', $id)->orderBy('id', 'ASC')->get();
        $data['products']               = Product::whereIn('id', $data['poItems']->pluck('item_id')->all())->get()->keyBy('id');
        $data['stockAlreadyReceived']   = $stockAlreadyReceived;
        echo $this->admin_after_login_layout($title,$page_name,$data);
    }
    private function parseSelectedProductIds($productIds){
        if(is_array($productIds)){
            $productIds = implode(',', $productIds);
        }

        return collect(explode(',', (string)$productIds))
                ->map(function($id){
                    return trim($id);
                })
                ->filter(function($id){
                    return ctype_digit($id);
                })
                ->map(function($id){
                    return (int)$id;
                })
                ->filter(function($id){
                    return $id > 0;
                })
                ->unique()
                ->values()
                ->all();
    }
    private function parseSupplierId($supplierId){
        $supplierId = trim((string)$supplierId);
        if($supplierId === '' || !ctype_digit($supplierId)){
            return '';
        }

        $supplierId = (int)$supplierId;
        if($supplierId <= 0){
            return '';
        }

        return Supplier::where('id', '=', $supplierId)->where('status', '=', 1)->exists() ? $supplierId : '';
    }
    private function normalizeCurrencySymbol($currencySymbol){
        $currencySymbol = str_replace(['<', '>'], '', strip_tags(trim((string)$currencySymbol)));
        return (($currencySymbol != '')?mb_substr($currencySymbol, 0, 3):'$');
    }
    private function supplierItems($supplierId){
        return Product::select('id', 'name')
                        ->where('status', '=', 1)
                        ->where('supplier_id', '=', $supplierId)
                        ->orderBy('name', 'ASC')
                        ->get();
    }
    private function itemsBelongToSupplier($itemIds, $supplierId){
        if(!is_array($itemIds) || count($itemIds) === 0){
            return true;
        }

        $validItemIds = collect($itemIds)->map(function($itemId){
            $itemId = trim((string)$itemId);
            return ctype_digit($itemId) && (int)$itemId > 0 ? (int)$itemId : null;
        });

        if($validItemIds->contains(null)){
            return false;
        }

        $validItemIds = $validItemIds->unique()->values();
        return Product::whereIn('id', $validItemIds)
                        ->where('supplier_id', '=', $supplierId)
                        ->where('status', '=', 1)
                        ->count() === $validItemIds->count();
    }
    private function insertPurchaseOrderItems($purchase_order_id, $postData){
        $item_id                = $postData['item_id'];
        $supplier_sku           = $postData['supplier_sku'];
        $merchant_sku           = $postData['merchant_sku'];
        $item_name              = $postData['item_name'];
        $qty                    = $postData['qty'];
        $cost_price             = $postData['cost_price'];
        $tax_percent            = $postData['tax_percent'];
        $tax_amount             = $postData['tax_amount'];
        $total_inc_tax          = $postData['total_inc_tax'];

        for($k=0;$k<count($item_id);$k++){
            $fields2 = [
                'purchase_order_id'         => $purchase_order_id,
                'item_id'                   => $item_id[$k],
                'supplier_sku'              => $supplier_sku[$k],
                'merchant_sku'              => $merchant_sku[$k],
                'item_name'                 => $item_name[$k],
                'qty'                       => $qty[$k],
                'cost_price'                => $cost_price[$k],
                'tax_percent'               => $tax_percent[$k],
                'tax_amount'                => $tax_amount[$k],
                'total_inc_tax'             => $total_inc_tax[$k],
            ];
            PurchaseOrderItem::insert($fields2);
        }
    }
    private function purchaseOrderHasReceivedStock($purchaseOrder){
        return (int)$purchaseOrder->status === 2
            || WarehouseStock::where('po_id', '=', $purchaseOrder->id)->exists()
            || ShopStock::where('note', 'LIKE', '%Received from PO '.$purchaseOrder->po_no.'%')->exists();
    }
    private function generatePurchaseOrderPdf($id){
        $data['poData']                 = PurchaseOrder::where('id', '=', $id)->first();
        $data['id']                     = $id;
        $po_no                          = (($data['poData'])?$data['poData']->po_no:'');
        $message                        = view('admin.maincontents.purchase-order.pdf-po', $data);
        $options                        = new Options();
        $options->set('defaultFont', 'Courier');
        $dompdf                         = new Dompdf($options);
        $dompdf->loadHtml($message);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $output                         = $dompdf->output();
        $filename                       = $po_no.'.pdf';
        $pdfFilePath                    = public_path('uploads/purchase-order/' . $filename);
        if (file_put_contents($pdfFilePath, $output, LOCK_EX) !== strlen($output)) {
            throw new \RuntimeException('Could not save the purchase order PDF.');
        }
        PurchaseOrder::where('id', '=', $id)->update(['invoice_file' => $filename]);
        return $pdfFilePath;
    }
}
