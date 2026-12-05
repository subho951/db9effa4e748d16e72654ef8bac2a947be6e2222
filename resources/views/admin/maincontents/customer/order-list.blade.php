@php
  use App\Helpers\Helper;
@endphp
<div class="container-xxl flex-grow-1 container-p-y">
  <h4 class="py-3 mb-4">
    <span class="text-muted fw-light"><a href="{{ url('admin/customer/list') }}">Customers</a> /</span>
    {{ $page_header }}
  </h4>
  <div class="card">
    <div class="card-body">
      <div class="dt-responsive table-responsive">
        <table @if($rows->isNotEmpty()) id="simpletable" @endif class="table table-striped table-bordered nowrap">
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col">Order No.</th>
              <th scope="col">Order Date/Time</th>
              <th scope="col">Order Info</th>
              <th scope="col">Net Amount</th>
              <th scope="col">Payment Mode</th>
              <th scope="col">Payment Status</th>
              <th scope="col">Payment Amount</th>
              <th scope="col">Payment Date/Time</th>
            </tr>
          </thead>
          <tbody>
            @forelse($rows as $row)
              <tr>
                <th scope="row">{{ $loop->iteration }}</th>
                <td><a href="{{ url('admin/customer/order-details/' . Helper::encoded($row->id)) }}" target="_blank" rel="noopener">{{ $row->order_no }}</a></td>
                <td>{{ $row->created_at?->format('M d, Y h:i A') ?? '—' }}</td>
                <td>
                  @if($row->delivery_mode === 'Pickup')
                    <strong>Pickup</strong><br>
                    {{ $row->pickup_name }}<br>
                    {{ $row->pickup_phone }}<br>
                    {{ $row->pickup_email }}
                  @else
                    <strong>Delivery</strong><br>
                    {{ $row->delivery_name }}<br>
                    {{ $row->delivery_phone }}<br>
                    {{ $row->delivery_email }}<br>
                    {{ $row->delivery_address }} {{ $row->delivery_suburb }}<br>
                    {{ $row->delivery_state }} {{ $row->delivery_postcode }}
                  @endif
                </td>
                <td>${{ number_format((float) $row->net_amount, 2) }}</td>
                <td>{{ $row->payment_mode }}</td>
                <td>
                  @if($row->payment_status)
                    <span class="badge bg-success">PAID</span>
                  @else
                    <span class="badge bg-danger">UNPAID</span>
                  @endif
                </td>
                <td>${{ number_format((float) $row->payment_amount, 2) }}</td>
                <td>{{ $row->payment_date_time ? \Carbon\Carbon::parse($row->payment_date_time)->format('M d, Y h:i A') : '—' }}</td>
              </tr>
            @empty
              <tr>
                <td colspan="9" class="text-center">No {{ strtolower($page_header) }} found.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
