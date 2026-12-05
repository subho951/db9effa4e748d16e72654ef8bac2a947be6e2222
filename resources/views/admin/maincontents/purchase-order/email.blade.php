<div class="container-xxl flex-grow-1 container-p-y">
  <h4 class="py-3 mb-4">Email Purchase Order {{ $order->po_no }}</h4>
  <div class="card">
    <div class="card-body">
      <form method="POST" action="{{ url('admin/purchase-orders/email/' . \App\Helpers\Helper::encoded($order->id)) }}">
        @csrf
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input class="form-control @error('email') is-invalid @enderror" id="email" name="email" type="email" value="{{ old('email', $email) }}" maxlength="254" required>
          @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
          <label class="form-label" for="cc">CC (optional)</label>
          <input class="form-control @error('cc') is-invalid @enderror" id="cc" name="cc" type="email" value="{{ old('cc') }}" maxlength="254">
          @error('cc') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
          <label class="form-label" for="subject">Subject</label>
          <input class="form-control @error('subject') is-invalid @enderror" id="subject" name="subject" value="{{ old('subject', 'Purchase Order ' . $order->po_no) }}" maxlength="255" required>
          @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
          <label class="form-label" for="message">Message</label>
          <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="8" maxlength="10000" required>{{ old('message', $message) }}</textarea>
          @error('message') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <p class="mb-3"><strong>Attachment</strong> {{ $order->invoice_file ?: $order->po_no . '.pdf' }}</p>
        <button class="btn btn-primary" type="submit">Send email</button>
        <a class="btn btn-outline-secondary" href="{{ url('admin/purchase-orders/list') }}">Cancel</a>
      </form>
    </div>
  </div>
</div>
