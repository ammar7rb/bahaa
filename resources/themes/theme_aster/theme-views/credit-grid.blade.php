<section class="container py-4" dir="rtl" id="credit-products-grid">
    <h2 class="h4 mb-3">منتجات متاحة بالدفع لاحقًا</h2>
    <div class="row g-3">
        @foreach($products as $product)
            @php($img = $product->thumbnail_full_url['path'] ?? null)
            <div class="col-12 col-sm-6 col-lg-3 mb-3">
                <div class="card h-100">
                    <a href="{{ route('product', $product->slug) }}">
                        @if($img)<img class="card-img-top" style="aspect-ratio:1;object-fit:cover" src="{{ $img }}" alt="{{ $product->name }}">@endif
                    </a>
                    <div class="card-body d-flex flex-column">
                        <h3 class="h5">{{ $product->name }}</h3>
                        <p class="mt-auto">{{ webCurrencyConverter(amount: $product->unit_price) }}</p>
                        <a class="btn btn--primary" href="{{ route('product', $product->slug) }}">طلب ائتمان</a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>
