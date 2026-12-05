<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\GeneralSetting;
use App\Models\Order;

use Auth;
use Session;
use Helper;
use Hash;
use DB;
class CustomerController extends Controller
{
    private const ORDER_MODES = [
        'pickup' => ['Pickup', 'pickup_phone'],
        'delivery' => ['Deliver', 'delivery_phone'],
    ];

    public function __construct()
    {        
        $this->data = array(
            'title'             => 'Customer',
            'controller'        => 'CustomerController',
            'controller_route'  => 'customer',
            'primary_key'       => 'id',
        );
    }
    /* list */
        public function list(){
            $data['module']                 = $this->data;
            $title                          = $this->data['title'].' List';
            $page_name                      = 'customer.list';
            $data['rows1']                  = $this->customersByMode('pickup');
            $data['rows2']                  = $this->customersByMode('delivery');
            echo $this->admin_after_login_layout($title,$page_name,$data);
        }
    /* list */
    private function customersByMode(string $mode)
    {
        [$deliveryMode, $phoneColumn] = self::ORDER_MODES[$mode];
        $customers = Order::where('status', 5)
            ->where('delivery_mode', $deliveryMode)
            ->selectRaw('MAX(id) as latest_id, MIN(created_at) as customer_created_at, COUNT(*) as order_count')
            ->groupBy($phoneColumn)
            ->groupByRaw("CASE WHEN $phoneColumn IS NULL OR TRIM($phoneColumn) = '' THEN id END");

        return Order::joinSub($customers, 'customers', 'orders.id', '=', 'customers.latest_id')
            ->select('orders.*', 'customers.customer_created_at', 'customers.order_count')
            ->withCasts(['customer_created_at' => 'datetime'])
            ->orderByDesc('orders.id')
            ->get();
    }

    public function customerOrders($id, ?string $mode = null)
    {
        $identifier = Helper::decoded($id);
        $orders = Order::where('status', 5);
        $heading = 'Customer Orders';

        if ($mode !== null) {
            abort_unless(isset(self::ORDER_MODES[$mode]) && ctype_digit($identifier), 404);
            [$deliveryMode, $phoneColumn] = self::ORDER_MODES[$mode];
            $orders->where('delivery_mode', $deliveryMode);
            $customerOrder = (clone $orders)->findOrFail($identifier);
            $phone = $customerOrder->{$phoneColumn};
            $heading = ucfirst($mode).' Orders';

            if (trim((string) $phone) === '') {
                $orders->whereKey($customerOrder->id);
            } else {
                $orders->where($phoneColumn, $phone);
            }
        } else {
            abort_if(trim($identifier) === '', 404);
            $orders->whereIn('delivery_mode', ['Pickup', 'Deliver'])
                ->where(function ($query) use ($identifier) {
                    $query->where('customer_phone', $identifier)
                        ->orWhere(fn ($pickup) => $pickup->where('delivery_mode', 'Pickup')->where('pickup_phone', $identifier))
                        ->orWhere(fn ($delivery) => $delivery->where('delivery_mode', 'Deliver')->where('delivery_phone', $identifier));
                });
        }

        return $this->admin_after_login_layout($heading, 'customer.order-list', [
            'module' => $this->data,
            'rows' => $orders->orderByDesc('id')->get(),
        ]);
    }
    /* customer orders  details */
        public function orderDetails($order_id){
            $order_id                       = Helper::decoded($order_id);
            $data['module']                 = $this->data;
            $data['getOrderDetail']         = Order::where('id', '=', $order_id)->first();
            return view('admin.maincontents.billing.print-invoice', $data);
        }
    /* customer orders  details */
}
