<section class="gcash-panel" aria-labelledby="gcashTitle">
  <div>
    <p class="service-eyebrow">Payment</p>
    <h2 id="gcashTitle">Pay with GCash</h2>
    <p class="meta">
      Please wait for our team to confirm your request and deposit amount before
      sending payment.
    </p>
  </div>
  <div class="gcash-qr" aria-label="RM Boutique GCash QR code">
    @if (file_exists(public_path('images/gcash-qr.png')))
      <img src="{{ asset('images/gcash-qr.png') }}" alt="RM Boutique GCash payment QR code" />
    @else
      <span>GCash QR image goes here</span>
    @endif
  </div>
  @unless (file_exists(public_path('images/gcash-qr.png')))
    <p class="gcash-note">
      The boutique’s GCash QR code has not been added yet. Please wait for staff
      to share payment instructions.
    </p>
  @endunless
</section>
