<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\GeneralSetting;
use App\Models\Admin;
use App\Models\EmailLog;
use App\Models\Enquiry;
use App\Models\UserActivity;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\Brand;
use App\Models\Supplier;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderDetail;
use Auth;
use Mail;
use App\Mail\ForgotPwdMail;
use Dompdf\Dompdf;
use PDF;
use Session;
use Helper;
use Hash;
use DB;

class UserController extends Controller
{
    /* authentication */
        public function login(Request $request){
            if($request->isMethod('post')){
                $postData = $request->all();
                $rules = [
                            'username'  => 'required|max:15',
                            'otp1'      => 'required|max:1',
                            'otp2'      => 'required|max:1',
                            'otp3'      => 'required|max:1',
                            'otp4'      => 'required|max:1',
                        ];
                if($this->validate($request, $rules)){
                    $otp1           = $postData['otp1'];
                    $otp2           = $postData['otp2'];
                    $otp3           = $postData['otp3'];
                    $otp4           = $postData['otp4'];
                    $password       = ($otp1.$otp2.$otp3.$otp4);
                    if(Auth::guard('admin')->attempt(['username' => $postData['username'], 'password' => $password, 'status' => 1])){
                        // Helper::pr(Auth::guard('admin')->user());
                        $sessionData = Auth::guard('admin')->user();
                        // if($sessionData->type != 'SO'){
                            $request->session()->put('user_id', $sessionData->id);
                            $request->session()->put('name', $sessionData->name);
                            $request->session()->put('type', $sessionData->type);
                            $request->session()->put('email', $sessionData->email);
                            $request->session()->put('username', $sessionData->username);
                            $request->session()->put('is_admin_login', 1);

                            /* user activity */
                                $activityData = [
                                    'user_email'        => $sessionData->email,
                                    'user_name'         => $sessionData->name,
                                    'user_type'         => 'ADMIN',
                                    'ip_address'        => $request->ip(),
                                    'activity_type'     => 1,
                                    'activity_details'  => 'SignIn Success !!!',
                                    'platform_type'     => 'WEB',
                                ];
                                UserActivity::insert($activityData);
                            /* user activity */
                            // Helper::pr($request->session());

                            if($sessionData->type == 'MA'){
                                return redirect('admin/dashboard');
                            } else {
                                return redirect('admin/billing/list');
                            }
                        // } else {
                        //     /* user activity */
                        //         $activityData = [
                        //             'user_email'        => $postData['username'],
                        //             'user_name'         => 'Master Admin',
                        //             'user_type'         => 'ADMIN',
                        //             'ip_address'        => $request->ip(),
                        //             'activity_type'     => 0,
                        //             'activity_details'  => 'You Are Not Authorized To SignIn Here !!!',
                        //             'platform_type'     => 'WEB',
                        //         ];
                        //         UserActivity::insert($activityData);
                        //     /* user activity */
                        //     return redirect()->back()->with('error_message', 'You Are Not Authorize To SignIn Here !!!');
                        // }
                    } else {
                        /* user activity */
                            $activityData = [
                                'user_email'        => $postData['username'],
                                'user_name'         => 'Master Admin',
                                'user_type'         => 'ADMIN',
                                'ip_address'        => $request->ip(),
                                'activity_type'     => 0,
                                'activity_details'  => 'Invalid Username Or PIN !!!',
                                'platform_type'     => 'WEB',
                            ];
                            UserActivity::insert($activityData);
                        /* user activity */
                        return redirect()->back()->with('error_message', 'Invalid Username Or PIN !!!');
                    }
                } else {
                    return redirect()->back()->with('error_message', 'All Fields Required !!!');
                }
            }
            $data                           = [];
            $title                          = 'Sign In';
            $page_name                      = 'signin';
            echo $this->admin_before_login_layout($title,$page_name,$data);
        }
        public function forgotPassword(Request $request){
            if($request->isMethod('post')){
                $postData = $request->all();
                $rules = [
                            'username' => 'required|max:255',
                        ];
                if($this->validate($request, $rules)){
                    $checkEmail                   = Admin::where('username','=',$postData['username'])->get();
                    if(count($checkEmail) > 0){
                        $row     =  Admin::where('username', '=', $postData['username'])->first();
                        $otp     =  rand(999,10000);
                        $fields  =  [
                                        'remember_token' => $otp
                                    ];
                        Admin::where('id', '=', $row->id)->update($fields);
                        $to = $row->email;
                        $subject = "Reset PIN";
                        $message = "Your Reset PIN is :" . $otp;
                        // $this->sendMail('avijit@keylines.net',$subject,$message);
                        return redirect('/admin/validateOtp/'.Helper::encoded($row->id))->with('success_message', 'OTP Sent To Your Registered Email !!!');
                    }else{
                        return redirect()->back()->with('error_message', 'We Don\'t Recognized Your Username !!!');
                    }
                } else {
                    return redirect()->back()->with('error_message', 'All Fields Required !!!');
                }
            }
            $data                           = [];
            $title                          = 'Forgot PIN';
            $page_name                      = 'forgot-password';
            echo $this->admin_before_login_layout($title,$page_name,$data);
        }
        public function validateOtp(Request $request, $id){
            $id                             = Helper::decoded($id);
            $data['id']                     = $id;
            $checkUser                      = Admin::where('id', '=', $id)->first();
            $data['email']                  = (($checkUser)?$checkUser->email:'');

            if($request->isMethod('post')){
                $postData = $request->all();
                $rules = [
                            'otp1'     => 'required|max:1',
                            'otp2'     => 'required|max:1',
                            'otp3'     => 'required|max:1',
                            'otp4'     => 'required|max:1',
                        ];
                if($this->validate($request, $rules)){
                    // $id     = $postData['id'];
                    $otp1   = $postData['otp1'];
                    $otp2   = $postData['otp2'];
                    $otp3   = $postData['otp3'];
                    $otp4   = $postData['otp4'];
                    $newotp    = ($otp1.$otp2.$otp3.$otp4);
                    $checkUser = Admin::where('id', '=', $id)->first();
                    if($checkUser){
                        $otp = $checkUser->remember_token;
                        if($otp == $newotp){
                            $postData = [
                                            'remember_token'        => '',
                                        ];
                            Admin::where('id', '=', $checkUser->id)->update($postData);
                            return redirect('/admin/changePassword/'.Helper::encoded($checkUser->id))->with('success_message', 'OTP Validated. Just Reset Your PIN !!!');
                        } else {
                            return redirect()->back()->with('error_message', 'OTP Mismatched !!!');
                        }
                    } else {
                        return redirect()->back()->with('error_message', 'We Don\'t Recognize You !!!');
                    }
                } else {
                    return redirect()->back()->with('error_message', 'All Fields Required !!!');
                }
            }
            $title                          = 'Validate OTP';
            $page_name                      = 'validotp';
            echo $this->admin_before_login_layout($title,$page_name,$data);
        }
        public function resendOtp(Request $request, $email){
            $email                          = Helper::decoded($email);
            $checkEmail                     = Admin::where('email','=',$email)->first();
            if($checkEmail){
                $row     =  Admin::where('email', '=', $email)->first();
                $otp     =  rand(999,10000);
                $fields  =  [
                                'remember_token' => $otp
                            ];
                Admin::where('id', '=', $row->id)->update($fields);
                $to = $row->email;
                $subject = "Reset PIN";
                $message = "Your Reset PIN is :" . $otp;
                // $this->sendMail('avijit@keylines.net',$subject,$message);
                return redirect('/admin/validateOtp/'.Helper::encoded($row->id))->with('success_message', 'OTP Resend To Your Registered Email !!!');
            }else{
                return redirect()->back()->with('error_message', 'We Don\'t Recognized Your Email !!!');
            }
        }
        public function changePassword(Request $request ,$id){
            $ID = Helper::decoded($id);
            if($request->isMethod('post')){
                $postData = $request->all();
                $getAdmin                     = Admin::where('id','=',$ID)->first();
                if($postData['new_password'] != $postData['confirm_password'] ){
                    return redirect()->back()->with('error_message', 'PIN Doesn\'t match !!!');
                } else {
                    if(!Hash::check($postData['new_password'], $getAdmin->password)){
                        $postData = [
                                        'password'        => Hash::make($postData['new_password']),
                                    ];
                        Admin::where('id', '=', $ID)->update($postData);
                        return redirect('/admin')->with('success_message', 'PIN Reset Successfully. Please Sign In !!!');
                    } else {
                        return redirect()->back()->with('error_message', 'New PIN Can\'t Be Same With Old PIN !!!');
                    }
                }
            }
            $data                           = [];
            $title                          = 'Reset PIN';
            $page_name                      = 'reset-password';
            echo $this->admin_before_login_layout($title,$page_name,$data);
        }
        public function logout(Request $request){
            $user_email                             = $request->session()->get('email');
            $user_name                              = $request->session()->get('name');
            /* user activity */
                $activityData = [
                    'user_email'        => $user_email,
                    'user_name'         => $user_name,
                    'user_type'         => 'ADMIN',
                    'ip_address'        => $request->ip(),
                    'activity_type'     => 2,
                    'activity_details'  => 'You Are Successfully Logged Out !!!',
                    'platform_type'     => 'WEB',
                ];
                UserActivity::insert($activityData);
            /* user activity */
            $request->session()->forget(['user_id', 'name', 'email']);
            // Helper::pr(session()->all());die;
            Auth::guard('admin')->logout();
            return redirect()->back()->with('success_message', 'You Are Successfully Logged Out !!!');
        }
    /* authentication */
    /* dashboard */
        private function parseDashboardDate($date, $fallback){
            if(trim((string)$date) == ''){
                return $fallback;
            }

            try {
                return Carbon::parse($date)->toDateString();
            } catch (\Exception $e) {
                return $fallback;
            }
        }

        private function dashboardDateRange(Request $request){
            $today      = Carbon::today();
            $preset     = $request->date_preset ?: 'this_month';
            $fromDate   = $today->copy()->startOfMonth()->toDateString();
            $toDate     = $today->toDateString();

            if($request->filled('from_date') || $request->filled('to_date')){
                $preset = $request->date_preset ?: 'custom';
            }

            if($preset == 'today'){
                $fromDate = $today->toDateString();
                $toDate   = $today->toDateString();
            } elseif($preset == 'yesterday'){
                $fromDate = $today->copy()->subDay()->toDateString();
                $toDate   = $today->copy()->subDay()->toDateString();
            } elseif($preset == 'last_7'){
                $fromDate = $today->copy()->subDays(6)->toDateString();
                $toDate   = $today->toDateString();
            } elseif($preset == 'last_30'){
                $fromDate = $today->copy()->subDays(29)->toDateString();
                $toDate   = $today->toDateString();
            } elseif($preset == 'last_month'){
                $lastMonth = $today->copy()->subMonthNoOverflow();
                $fromDate  = $lastMonth->copy()->startOfMonth()->toDateString();
                $toDate    = $lastMonth->copy()->endOfMonth()->toDateString();
            } elseif($preset == 'custom'){
                $fromDate = $this->parseDashboardDate($request->from_date, $fromDate);
                $toDate   = $this->parseDashboardDate($request->to_date, $toDate);
            }

            if(strtotime($fromDate) > strtotime($toDate)){
                $tmp      = $fromDate;
                $fromDate = $toDate;
                $toDate   = $tmp;
            }

            return [
                'from_date'   => $fromDate,
                'to_date'     => $toDate,
                'date_preset' => $preset,
            ];
        }

        private function applyDashboardDateRange($query, $fromDate, $toDate, $column = 'orders.order_date'){
            return $query->whereDate($column, '>=', $fromDate)
                         ->whereDate($column, '<=', $toDate);
        }

        private function applyDashboardLineSearch($query, $searchKeyword){
            $searchKeyword = trim((string)$searchKeyword);
            if($searchKeyword == ''){
                return $query;
            }

            $like = '%'.$searchKeyword.'%';
            return $query->where(function($q) use ($like){
                $q->where('orders.order_no', 'LIKE', $like)
                    ->orWhere('orders.customer_name', 'LIKE', $like)
                    ->orWhere('orders.customer_phone', 'LIKE', $like)
                    ->orWhere('orders.customer_email', 'LIKE', $like)
                    ->orWhere('orders.customer_tag', 'LIKE', $like)
                    ->orWhere('orders.delivery_name', 'LIKE', $like)
                    ->orWhere('orders.pickup_name', 'LIKE', $like)
                    ->orWhere('products.name', 'LIKE', $like)
                    ->orWhere('products.receipt_short_name', 'LIKE', $like)
                    ->orWhere('products.shelf_tag_short_name', 'LIKE', $like)
                    ->orWhere('products.sku', 'LIKE', $like)
                    ->orWhere('products.barcode', 'LIKE', $like)
                    ->orWhere('products.style', 'LIKE', $like)
                    ->orWhere('products.supplier_sku', 'LIKE', $like)
                    ->orWhere('products.supplier_product_name', 'LIKE', $like)
                    ->orWhere('brands.name', 'LIKE', $like)
                    ->orWhere('suppliers.name', 'LIKE', $like)
                    ->orWhere('product_categories.name', 'LIKE', $like);
            });
        }

        private function dashboardOrderSearch($query, $searchKeyword){
            $searchKeyword = trim((string)$searchKeyword);
            if($searchKeyword == ''){
                return $query;
            }

            $like = '%'.$searchKeyword.'%';
            return $query->where(function($q) use ($like){
                $q->where('orders.order_no', 'LIKE', $like)
                    ->orWhere('orders.customer_name', 'LIKE', $like)
                    ->orWhere('orders.customer_phone', 'LIKE', $like)
                    ->orWhere('orders.customer_email', 'LIKE', $like)
                    ->orWhere('orders.customer_tag', 'LIKE', $like)
                    ->orWhere('orders.delivery_name', 'LIKE', $like)
                    ->orWhere('orders.pickup_name', 'LIKE', $like)
                    ->orWhereExists(function($exists) use ($like){
                        $exists->select(DB::raw(1))
                            ->from('order_details')
                            ->leftJoin('products', 'order_details.item_id', '=', 'products.id')
                            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
                            ->leftJoin('suppliers', 'products.supplier_id', '=', 'suppliers.id')
                            ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
                            ->whereColumn('order_details.order_id', 'orders.id')
                            ->where(function($item) use ($like){
                                $item->where('products.name', 'LIKE', $like)
                                    ->orWhere('products.receipt_short_name', 'LIKE', $like)
                                    ->orWhere('products.shelf_tag_short_name', 'LIKE', $like)
                                    ->orWhere('products.sku', 'LIKE', $like)
                                    ->orWhere('products.barcode', 'LIKE', $like)
                                    ->orWhere('products.style', 'LIKE', $like)
                                    ->orWhere('products.supplier_sku', 'LIKE', $like)
                                    ->orWhere('products.supplier_product_name', 'LIKE', $like)
                                    ->orWhere('brands.name', 'LIKE', $like)
                                    ->orWhere('suppliers.name', 'LIKE', $like)
                                    ->orWhere('product_categories.name', 'LIKE', $like);
                            });
                    });
            });
        }

        private function buildDashboardSalesSummary($fromDate, $toDate, $searchKeyword){
            $generalSetting = GeneralSetting::find(1);
            $taxPercent     = (($generalSetting)?(float)$generalSetting->tax_percent:0);
            $taxMultiplier  = 1 + ($taxPercent / 100);

            $lineQuery = DB::table('order_details')
                ->join('orders', 'order_details.order_id', '=', 'orders.id')
                ->leftJoin('products', 'order_details.item_id', '=', 'products.id')
                ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
                ->leftJoin('suppliers', 'products.supplier_id', '=', 'suppliers.id')
                ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
                ->where('orders.status', '=', 5);

            $lineQuery = $this->applyDashboardDateRange($lineQuery, $fromDate, $toDate, 'orders.order_date');
            $lineQuery = $this->applyDashboardLineSearch($lineQuery, $searchKeyword);

            $lineSummary = $lineQuery
                ->selectRaw('COALESCE(SUM(CASE WHEN order_details.subtotal >= 0 THEN order_details.subtotal ELSE 0 END), 0) as positive_subtotal')
                ->selectRaw('COALESCE(SUM(CASE WHEN order_details.subtotal < 0 OR order_details.price < 0 THEN ABS(order_details.subtotal) ELSE 0 END), 0) as refunds')
                ->selectRaw('COALESCE(SUM(CASE WHEN order_details.subtotal >= 0 THEN order_details.discount_amount ELSE 0 END), 0) as line_discounts')
                ->selectRaw('COALESCE(SUM(CASE WHEN order_details.subtotal >= 0 THEN COALESCE(products.cost_price_ex_tax, 0) * order_details.qty ELSE 0 END), 0) as cogs')
                ->first();

            $orderDiscountQuery = Order::where('status', '=', 5);
            $orderDiscountQuery = $this->applyDashboardDateRange($orderDiscountQuery, $fromDate, $toDate, 'order_date');

            $discounts = trim((string)$searchKeyword) == ''
                ? (float)$orderDiscountQuery->sum('discount_amount')
                : (float)$lineSummary->line_discounts;

            $deliveryQuery = DB::table('orders')->where('orders.status', '=', 5);
            $deliveryQuery = $this->applyDashboardDateRange($deliveryQuery, $fromDate, $toDate, 'orders.order_date');
            $deliveryQuery = $this->dashboardOrderSearch($deliveryQuery, $searchKeyword);

            $salesInc    = max(0, ((float)$lineSummary->positive_subtotal - $discounts));
            $salesEx     = ($taxMultiplier > 0) ? ($salesInc / $taxMultiplier) : $salesInc;
            $cogs        = (float)$lineSummary->cogs;
            $grossProfit = $salesEx - $cogs;
            $margin      = ($cogs > 0) ? ((($salesEx / $cogs) - 1) * 100) : 0;

            return [
                'sales_inc'    => $salesInc,
                'sales_ex'     => $salesEx,
                'refunds'      => (float)$lineSummary->refunds,
                'discounts'    => $discounts,
                'cogs'         => $cogs,
                'gross_profit' => $grossProfit,
                'margin'       => $margin,
                'delivery'     => (float)$deliveryQuery->sum('delivery_amount'),
                'tax_percent'  => $taxPercent,
            ];
        }

        public function dashboard(Request $request){
            $data                           = [];
            $today                          = Carbon::today()->toDateString();
            $monthStart                     = Carbon::now()->startOfMonth()->toDateString();
            $completedOrdersQuery           = Order::where('status', '=', 5);
            $summaryRange                   = $this->dashboardDateRange($request);
            $data['summaryFromDate']        = $summaryRange['from_date'];
            $data['summaryToDate']          = $summaryRange['to_date'];
            $data['summaryDatePreset']      = $summaryRange['date_preset'];
            $data['summarySearchKeyword']   = trim((string)$request->summary_filter);
            $data['salesSummary']           = $this->buildDashboardSalesSummary($data['summaryFromDate'], $data['summaryToDate'], $data['summarySearchKeyword']);

            $data['totalSaleOperators']     = Admin::where('type', '=', 'SO')->where('status', '!=', 3)->count();
            $data['activeSaleOperators']    = Admin::where('type', '=', 'SO')->where('status', '=', 1)->count();
            $data['totalBrands']            = Brand::where('status', '!=', 3)->count();
            $data['totalSuppliers']         = Supplier::where('status', '!=', 3)->count();
            $data['totalProducts']          = Product::where('status', '!=', 3)->count();
            $data['activeProducts']         = Product::where('status', '=', 1)->count();
            $data['customerCount']          = Order::where('status', '=', 5)
                                                    ->whereNotNull('customer_phone')
                                                    ->where('customer_phone', '!=', '')
                                                    ->distinct('customer_phone')
                                                    ->count('customer_phone');
            $data['totalBillsCount']        = (clone $completedOrdersQuery)->count();
            $data['totalBillsAmount']       = (clone $completedOrdersQuery)->sum('net_amount');
            $data['todayBillsCount']        = (clone $completedOrdersQuery)->whereDate('order_date', '=', $today)->count();
            $data['todayBillsAmount']       = (clone $completedOrdersQuery)->whereDate('order_date', '=', $today)->sum('net_amount');
            $data['monthBillsCount']        = (clone $completedOrdersQuery)->whereDate('order_date', '>=', $monthStart)->count();
            $data['monthBillsAmount']       = (clone $completedOrdersQuery)->whereDate('order_date', '>=', $monthStart)->sum('net_amount');
            $data['ongoingBillsCount']      = Order::where('status', '<', 3)->count();
            $data['recallBillsCount']       = Order::where('status', '=', 3)->count();

            $data['shopStockQty']           = Product::where('status', '!=', 3)->sum('shop_stock');
            $data['warehouseStockQty']      = Product::where('status', '!=', 3)->sum('warehouse_stock');
            $data['lowStockCount']          = Product::where('status', '!=', 3)
                                                    ->whereRaw('(COALESCE(shop_stock, 0) + COALESCE(warehouse_stock, 0)) > 0')
                                                    ->whereRaw('(COALESCE(shop_stock, 0) + COALESCE(warehouse_stock, 0)) <= 5')
                                                    ->count();
            $data['outOfStockCount']        = Product::where('status', '!=', 3)
                                                    ->whereRaw('(COALESCE(shop_stock, 0) + COALESCE(warehouse_stock, 0)) <= 0')
                                                    ->count();

            $data['operatorStats']          = Admin::leftJoin('orders', function($join) {
                                                        $join->on('admins.id', '=', 'orders.operator_id')
                                                            ->where('orders.status', '=', 5);
                                                    })
                                                    ->select(
                                                        'admins.id',
                                                        'admins.name',
                                                        DB::raw('COUNT(orders.id) as bill_count'),
                                                        DB::raw('COALESCE(SUM(orders.net_amount), 0) as bill_amount')
                                                    )
                                                    ->where('admins.type', '=', 'SO')
                                                    ->where('admins.status', '!=', 3)
                                                    ->groupBy('admins.id', 'admins.name')
                                                    ->orderByDesc('bill_amount')
                                                    ->get();

            $data['productStockRows']       = Product::select(
                                                        'id',
                                                        'sku',
                                                        'name',
                                                        'receipt_short_name',
                                                        'shop_stock',
                                                        'warehouse_stock',
                                                        DB::raw('(COALESCE(shop_stock, 0) + COALESCE(warehouse_stock, 0)) as total_stock')
                                                    )
                                                    ->where('status', '!=', 3)
                                                    ->orderBy('total_stock', 'ASC')
                                                    ->orderBy('name', 'ASC')
                                                    ->limit(10)
                                                    ->get();

            $data['topProducts']            = OrderDetail::join('orders', 'order_details.order_id', '=', 'orders.id')
                                                    ->join('products', 'order_details.item_id', '=', 'products.id')
                                                    ->select(
                                                        'products.sku',
                                                        'products.receipt_short_name',
                                                        'products.name',
                                                        DB::raw('SUM(order_details.qty) as total_qty'),
                                                        DB::raw('SUM(order_details.subtotal) as total_amount')
                                                    )
                                                    ->where('orders.status', '=', 5)
                                                    ->groupBy('products.id', 'products.sku', 'products.receipt_short_name', 'products.name')
                                                    ->orderByDesc('total_qty')
                                                    ->limit(5)
                                                    ->get();

            $data['paymentModeStats']       = Order::select('payment_mode', DB::raw('COUNT(*) as bill_count'), DB::raw('COALESCE(SUM(net_amount), 0) as bill_amount'))
                                                    ->where('status', '=', 5)
                                                    ->groupBy('payment_mode')
                                                    ->orderByDesc('bill_amount')
                                                    ->get();
            $data['deliveryModeStats']      = Order::select('delivery_mode', DB::raw('COUNT(*) as bill_count'), DB::raw('COALESCE(SUM(net_amount), 0) as bill_amount'))
                                                    ->where('status', '=', 5)
                                                    ->groupBy('delivery_mode')
                                                    ->orderByDesc('bill_count')
                                                    ->get();
            $data['recentBills']            = Order::select('id', 'order_no', 'order_date', 'order_time', 'operator_id', 'customer_name', 'customer_phone', 'delivery_mode', 'payment_mode', 'net_amount')
                                                    ->where('status', '=', 5)
                                                    ->orderBy('id', 'DESC')
                                                    ->limit(20)
                                                    ->get();
            $data['operatorNames']          = Admin::whereIn('id', $data['recentBills']->pluck('operator_id')->filter()->unique())
                                                    ->pluck('name', 'id')
                                                    ->toArray();
            $data['salesTrend']             = Order::select('order_date', DB::raw('COUNT(*) as bill_count'), DB::raw('COALESCE(SUM(net_amount), 0) as bill_amount'))
                                                    ->where('status', '=', 5)
                                                    ->whereDate('order_date', '>=', Carbon::now()->subDays(6)->toDateString())
                                                    ->groupBy('order_date')
                                                    ->orderBy('order_date', 'ASC')
                                                    ->get();
            $title                          = 'Dashboard';
            $page_name                      = 'dashboard';
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* dashboard */
    /* settings */
        public function settings(Request $request){
            $uId                            = $request->session()->get('user_id');
            $data['uId']                    = $uId;
            $data['setting']                = GeneralSetting::where('id', '=', 1)->first();
            $data['admin']                  = Admin::where('id', '=', $uId)->first();
            $title                          = 'Settings';
            $page_name                      = 'settings';
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
        public function profile_settings(Request $request){
            $uId        = $request->session()->get('user_id');
            $row        = Admin::where('id', '=', $uId)->first();
            $postData   = $request->all();
            $rules      = [
                'name'            => 'required',
                'username'        => 'required',
                'mobile'          => 'required',
                'email'           => 'required',
            ];
            if($this->validate($request, $rules)){
                /* profile image */
                $imageFile      = $request->file('image');
                if($imageFile != ''){
                    $imageName      = $imageFile->getClientOriginalName();
                    $uploadedFile   = $this->upload_single_file('image', $imageName, '', 'image');
                    if($uploadedFile['status']){
                        $image = $uploadedFile['newFilename'];
                    } else {
                        return redirect()->back()->with(['error_message' => $uploadedFile['message']]);
                    }
                } else {
                    $image = $row->image;
                }
                /* profile image */
                $fields = [
                    'name'                  => $postData['name'],
                    'username'              => $postData['username'],
                    'mobile'                => $postData['mobile'],
                    'email'                 => $postData['email'],
                    'image'                 => $image
                ];
                // Helper::pr($fields);
                Admin::where('id', '=', $uId)->update($fields);
                return redirect()->back()->with('success_message', 'Profile Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function general_settings(Request $request){
            $row        = GeneralSetting::where('id', '=', 1)->first();
            $postData   = $request->all();
            $rules      = [
                'site_name'            => 'required',
                'site_phone'           => 'required',
                'site_mail'            => 'required',
                'system_email'         => 'required',
                'site_url'             => 'required',
            ];
            if($this->validate($request, $rules)){
                /* site logo */
                    $imageFile      = $request->file('site_logo');
                    if($imageFile != ''){
                        $imageName      = $imageFile->getClientOriginalName();
                        $uploadedFile   = $this->upload_single_file('site_logo', $imageName, '', 'image');
                        if($uploadedFile['status']){
                            $site_logo = $uploadedFile['newFilename'];
                        } else {
                            return redirect()->back()->with(['error_message' => $uploadedFile['message']]);
                        }
                    } else {
                        $site_logo = $row->site_logo;
                    }
                /* site logo */
                /* site footer logo */
                    $imageFile      = $request->file('site_footer_logo');
                    if($imageFile != ''){
                        $imageName      = $imageFile->getClientOriginalName();
                        $uploadedFile   = $this->upload_single_file('site_footer_logo', $imageName, '', 'image');
                        if($uploadedFile['status']){
                            $site_footer_logo = $uploadedFile['newFilename'];
                        } else {
                            return redirect()->back()->with(['error_message' => $uploadedFile['message']]);
                        }
                    } else {
                        $site_footer_logo = $row->site_footer_logo;
                    }
                /* site footer logo */
                /* site favicon */
                    $imageFile      = $request->file('site_favicon');
                    if($imageFile != ''){
                        $imageName      = $imageFile->getClientOriginalName();
                        $uploadedFile   = $this->upload_single_file('site_favicon', $imageName, '', 'image');
                        if($uploadedFile['status']){
                            $site_favicon = $uploadedFile['newFilename'];
                        } else {
                            return redirect()->back()->with(['error_message' => $uploadedFile['message']]);
                        }
                    } else {
                        $site_favicon = $row->site_favicon;
                    }
                /* site favicon */
                                
                $fields = [
                    'site_name'                         => $postData['site_name'],
                    'site_phone'                        => $postData['site_phone'],
                    'site_phone2'                       => $postData['site_phone2'],
                    'whatsapp_no'                       => $postData['whatsapp_no'],
                    'site_mail'                         => $postData['site_mail'],
                    'system_email'                      => $postData['system_email'],
                    'site_url'                          => $postData['site_url'],
                    'description'                       => $postData['description'],
                    'become_partner_text'               => $postData['become_partner_text'],
                    'copyright_statement'               => $postData['copyright_statement'],
                    'google_map_api_code'               => $postData['google_map_api_code'],
                    'google_analytics_code'             => $postData['google_analytics_code'],
                    'google_pixel_code'                 => $postData['google_pixel_code'],
                    'facebook_tracking_code'            => $postData['facebook_tracking_code'],
                    'twitter_profile'                   => $postData['twitter_profile'],
                    'facebook_profile'                  => $postData['facebook_profile'],
                    'instagram_profile'                 => $postData['instagram_profile'],
                    'linkedin_profile'                  => $postData['linkedin_profile'],
                    'youtube_profile'                   => $postData['youtube_profile'],
                    'tax_percent'                       => $postData['tax_percent'],
                    'site_logo'                         => $site_logo,
                    'site_footer_logo'                  => $site_footer_logo,
                    'site_favicon'                      => $site_favicon,
                ];
                // Helper::pr($fields);
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'General Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function change_password(Request $request){
            $uId        = $request->session()->get('user_id');
            $adminData  = Admin::where('id', '=', $uId)->first();
            $postData   = $request->all();
            $rules      = [
                'old_password'            => 'required|max:4|min:4',
                'new_password'            => 'required|max:4|min:4',
                'confirm_password'        => 'required|max:4|min:4',
            ];
            if($this->validate($request, $rules)){
                $old_password       = $postData['old_password'];
                $new_password       = $postData['new_password'];
                $confirm_password   = $postData['confirm_password'];
                if(Hash::check($old_password, $adminData->password)){
                    if($new_password == $confirm_password){
                        if(!Hash::check($postData['new_password'], $adminData->password)){
                            $fields = [
                                'password'            => Hash::make($new_password)
                            ];
                            Admin::where('id', '=', $uId)->update($fields);
                            return redirect()->back()->with('success_message', 'PIN Changed Successfully !!!');
                        } else {
                            return redirect()->back()->with('error_message', 'New PIN Can\'t Be Same With Old PIN !!!');
                        }
                    } else {
                        return redirect()->back()->with('error_message', 'New & Confirm PIN Does Not Matched !!!');
                    }
                } else {
                    return redirect()->back()->with('error_message', 'Current PIN Is Incorrect !!!');
                }
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function email_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'from_email'            => 'required',
                'from_name'             => 'required',
                'smtp_host'             => 'required',
                'smtp_username'         => 'required',
                'smtp_password'         => 'required',
                'smtp_port'             => 'required',
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'from_email'            => $postData['from_email'],
                    'from_name'             => $postData['from_name'],
                    'smtp_host'             => $postData['smtp_host'],
                    'smtp_username'         => $postData['smtp_username'],
                    'smtp_password'         => $postData['smtp_password'],
                    'smtp_port'             => $postData['smtp_port'],
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'Email Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function email_template(Request $request){
            $postData = $request->all();
            $rules = [
                'email_template_user_signup'            => 'required',
                'email_template_forgot_password'        => 'required',
                'email_template_change_password'        => 'required',
                'email_template_failed_login'           => 'required',
                'email_template_purchase_orders'        => 'nullable|string|max:10000',
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'email_template_user_signup_sender_name'            => $postData['email_template_user_signup_sender_name'],
                    'email_template_user_signup_subject'                => $postData['email_template_user_signup_subject'],
                    'email_template_user_signup'                        => $postData['email_template_user_signup'],
                    'email_template_forgot_password'                    => $postData['email_template_forgot_password'],
                    'email_template_change_password'                    => $postData['email_template_change_password'],
                    'email_template_failed_login'                       => $postData['email_template_failed_login'],
                    'email_template_contactus'                          => $postData['email_template_purchase_orders'] ?? '',
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'Email Templates Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function sms_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'sms_authentication_key'            => 'required',
                'sms_sender_id'                     => 'required',
                'sms_base_url'                      => 'required',
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'sms_authentication_key'            => $postData['sms_authentication_key'],
                    'sms_sender_id'                     => $postData['sms_sender_id'],
                    'sms_base_url'                      => $postData['sms_base_url'],
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'SMS Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function color_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'header_color'            => 'required',
                'sidebar_color'           => 'required',
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'header_color'            => $postData['header_color'],
                    'sidebar_color'           => $postData['sidebar_color'],
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'Color Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function footer_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'footer_text'            => 'required',
            ];
            if($this->validate($request, $rules)){
                $footer_link_name_array = $postData['footer_link_name'];
                $footer_link_name       = [];
                if(!empty($footer_link_name_array)){
                    for($f=0;$f<count($footer_link_name_array);$f++){
                        if($footer_link_name_array[$f]){
                            $footer_link_name[]       = $footer_link_name_array[$f];
                        }
                    }
                }
                $footer_link_array = $postData['footer_link'];
                $footer_link       = [];
                if(!empty($footer_link_array)){
                    for($f=0;$f<count($footer_link_array);$f++){
                        if($footer_link_array[$f]){
                            $footer_link[]       = $footer_link_array[$f];
                        }
                    }
                }

                $footer_link_name_array2 = $postData['second_col_link_text'];
                $footer_link_name2       = [];
                if(!empty($footer_link_name_array2)){
                    for($f=0;$f<count($footer_link_name_array2);$f++){
                        if($footer_link_name_array2[$f]){
                            $footer_link_name2[]       = $footer_link_name_array2[$f];
                        }
                    }
                }
                $footer_link_array2 = $postData['second_col_link'];
                $footer_link2       = [];
                if(!empty($footer_link_array2)){
                    for($f=0;$f<count($footer_link_array2);$f++){
                        if($footer_link_array2[$f]){
                            $footer_link2[]       = $footer_link_array2[$f];
                        }
                    }
                }

                $footer_link_name_array3 = $postData['footer_link_name3'];
                $footer_link_name3       = [];
                if(!empty($footer_link_name_array3)){
                    for($f=0;$f<count($footer_link_name_array3);$f++){
                        if($footer_link_name_array3[$f]){
                            $footer_link_name3[]       = $footer_link_name_array3[$f];
                        }
                    }
                }
                $footer_link_array3 = $postData['footer_link3'];
                $footer_link3       = [];
                if(!empty($footer_link_array3)){
                    for($f=0;$f<count($footer_link_array3);$f++){
                        if($footer_link_array3[$f]){
                            $footer_link3[]       = $footer_link_array3[$f];
                        }
                    }
                }

                $fields = [
                    'footer_text'                   => $postData['footer_text'],
                    'footer_description'            => $postData['footer_description'],
                    'footer_link_name'              => json_encode($footer_link_name),
                    'footer_link'                   => json_encode($footer_link),
                    'footer_link_name2'             => json_encode($footer_link_name2),
                    'footer_link2'                  => json_encode($footer_link2),
                    'footer_link_name3'             => json_encode($footer_link_name3),
                    'footer_link3'                  => json_encode($footer_link3),
                ];
                // Helper::pr($fields);
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'Footer Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function seo_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'meta_title'            => 'required',
                'meta_description'      => 'required'
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'meta_title'            => $postData['meta_title'],
                    'meta_description'      => $postData['meta_description']
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'SEO Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function payment_settings(Request $request){
            $postData = $request->all();
            $rules = [
                'stripe_payment_type'   => 'required',
                'stripe_sandbox_sk'     => 'required',
                'stripe_sandbox_pk'     => 'required',
                'stripe_live_sk'        => 'required',
                'stripe_live_pk'        => 'required',
            ];
            if($this->validate($request, $rules)){
                $fields = [
                    'stripe_payment_type'   => $postData['stripe_payment_type'],
                    'stripe_sandbox_sk'     => $postData['stripe_sandbox_sk'],
                    'stripe_sandbox_pk'     => $postData['stripe_sandbox_pk'],
                    'stripe_live_sk'        => $postData['stripe_live_sk'],
                    'stripe_live_pk'        => $postData['stripe_live_pk'],
                ];
                GeneralSetting::where('id', '=', 1)->update($fields);
                return redirect()->back()->with('success_message', 'Payment Settings Updated Successfully !!!');
            } else {
                return redirect()->back()->with('error_message', 'All Fields Required !!!');
            }
        }
        public function signature_settings(Request $request){
            $postData = $request->all();
            /* signature */
                $signature                            = $postData['signature'];
                if(!empty($signature)){
                    $data = $signature;
                    list($type, $data) = explode(';', $data);
                    list(, $data)      = explode(',', $data);
                    $data = base64_decode($data);
                    $signatureVal   = uniqid() . '.png';
                    file_put_contents('public/uploads/' . $signatureVal, $data);
                }
            /* signature */
            $fields = [
                'owner_signature'                       => $signatureVal
            ];
            // Helper::pr($fields);
            GeneralSetting::where('id', '=', 1)->update($fields);
            return redirect()->back()->with('success_message', 'Owner Signature Settings Updated Successfully !!!');
        }
    /* settings */
    /* email logs */
        public function emailLogs(){
            $data['rows']                   = EmailLog::where('status', '=', 1)->orderBy('id', 'DESC')->get();
            $title                          = 'Email Logs';
            $page_name                      = 'email-logs';
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
        public function emailLogsDetails(Request $request,$id ){
            $id = Helper::decoded($id);
            $data['logData']                   = EmailLog::where('id', '=', $id)->orderBy('id', 'DESC')->first();
            $title                          = 'Email Logs Details';
            $page_name                      = 'email-logs-info';
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* email logs */
    /* login logs */
        public function loginLogs(){
            $data['rows1']                   = UserActivity::where('activity_type', '=', 0)->orderBy('activity_id', 'DESC')->get();
            $data['rows2']                   = UserActivity::where('activity_type', '=', 1)->orderBy('activity_id', 'DESC')->get();
            $data['rows3']                   = UserActivity::where('activity_type', '=', 2)->orderBy('activity_id', 'DESC')->get();
            $title                          = 'Login Logs';
            $page_name                      = 'login-logs';
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* login logs */
    public function commonDeleteImage($pageLink, $tableName, $fieldName, $primaryField, $refId){
        $postData = [$fieldName => ''];
        $pageLink = Helper::decoded($pageLink);
        DB::table($tableName)
                ->where($primaryField, '=', $refId)
                ->update($postData);
        return redirect()->to($pageLink)->with('success_message', 'Image Deleted Successfully !!!');
    }
}
