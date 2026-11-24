@extends('layouts.admin.app')
@section('title', 'لافتات الموقع')
@section('content')
@include('admin-views.partials._sigma-pages-style')
<div class="content container-fluid sp-page" id="banners-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1>لافتات الموقع</h1>
            <p>الصور الإعلانية اللي بتظهر في الصفحة الرئيسية. كل مكان تحت ليه صوره: تقدر تضيف صورة، تغيّرها، تخفيها، أو تمسحها. اللي مكتوب عليه «ظاهر» هو اللي العميل شايفه دلوقتي.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fi fi-rr-eye" aria-hidden="true"></i> افتح الصفحة الرئيسية</a>
    </div>

    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @foreach($placements as $type => $place)
        @php
            $liveItems = ($live[$type] ?? collect())->values();
            $hiddenItems = $hidden[$type] ?? collect();
            $shows = $place['shows'];
            $visibleCount = $shows === null ? $liveItems->count() : min($shows, $liveItems->count());
        @endphp
        <section class="sp-surface" id="place-{{ \Illuminate\Support\Str::slug($type) }}" aria-labelledby="place-title-{{ $loop->index }}">
            <header>
                <div>
                    <h2 id="place-title-{{ $loop->index }}">{{ $place['title'] }}</h2>
                    <p>{{ $place['hint'] }} المقاس المناسب تقريبًا {{ $place['size'] }} بكسل.</p>
                </div>
                <span class="sp-badge {{ $visibleCount ? 'is-ok' : '' }}">{{ $visibleCount ? $visibleCount.' ظاهر' : 'مفيش صور ظاهرة' }}</span>
            </header>
            <div class="sp-body">
                <div class="bn-grid">
                    @foreach($liveItems->concat($hiddenItems) as $banner)
                        @php
                            $position = $liveItems->search(fn ($b) => $b->id === $banner->id);
                            $isLive = $banner->published && $position !== false && ($shows === null || $position < $shows);
                            $state = !$banner->published ? ['مخفي', ''] : ($isLive ? ['ظاهر في الموقع', 'is-ok'] : ['مش ظاهر — المكان بياخد '.$shows.' بس', 'is-warn']);
                        @endphp
                        <article class="bn-card {{ $isLive ? '' : 'is-off' }}">
                            <div class="bn-image"><img src="{{ getStorageImages(path: $banner->photo_full_url, type: 'banner') }}" alt="{{ $banner->title ?: $place['title'] }}" loading="lazy"></div>
                            <div class="bn-info">
                                <span class="sp-badge {{ $state[1] }}">{{ $state[0] }}</span>
                                @if($banner->url)<a class="sp-cell-sub text-truncate d-block" href="{{ $banner->url }}" target="_blank" rel="noopener" dir="ltr">{{ $banner->url }}</a>@else<span class="sp-cell-sub">بيودّي على صفحة المنتجات</span>@endif
                            </div>
                            <details class="bn-edit">
                                <summary>تعديل</summary>
                                <form method="post" action="{{ route('admin.banner.care.update', $banner->id) }}" enctype="multipart/form-data" class="d-grid gap-2 mt-2">
                                    @csrf
                                    <label class="sp-field">صورة جديدة <small>سيبها فاضية لو مش عايز تغيّر الصورة</small><input type="file" name="image" accept="image/*" class="form-control form-control-sm"></label>
                                    <label class="sp-field">الرابط لما العميل يضغط <small>اختياري</small><input type="url" name="url" value="{{ $banner->url }}" class="form-control form-control-sm" dir="ltr" placeholder="https://sigma-eg.net/..."></label>
                                    <label class="sp-field">وصف قصير للصورة <small>اختياري</small><input type="text" name="title" value="{{ $banner->title }}" maxlength="191" class="form-control form-control-sm"></label>
                                    <input type="hidden" name="published" value="0">
                                    <label class="sp-chip"><input type="checkbox" name="published" value="1" @checked($banner->published)>ظاهرة في الموقع</label>
                                    <button class="btn btn-sm btn-primary">حفظ</button>
                                </form>
                                <form method="post" action="{{ route('admin.banner.care.delete', $banner->id) }}" class="mt-2" data-confirm-delete>
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger w-100"><i class="fi fi-rr-trash" aria-hidden="true"></i> مسح الصورة</button>
                                </form>
                            </details>
                        </article>
                    @endforeach

                    <form method="post" action="{{ route('admin.banner.care.store') }}" enctype="multipart/form-data" class="bn-card bn-add">
                        @csrf
                        <input type="hidden" name="banner_type" value="{{ $type }}">
                        <label class="bn-drop">
                            <i class="fi fi-rr-plus" aria-hidden="true"></i>
                            <strong>إضافة صورة</strong>
                            <span data-file-name>اختار صورة من جهازك</span>
                            <input type="file" name="image" accept="image/*" required class="visually-hidden" data-file-input>
                        </label>
                        <input type="url" name="url" class="form-control form-control-sm" dir="ltr" placeholder="الرابط (اختياري)" aria-label="الرابط لما العميل يضغط">
                        <button class="btn btn-sm btn-primary">إضافة</button>
                    </form>
                </div>
                @if($type === 'Popup Banner')<p class="sp-hint mt-3">لو أظهرت صورة جديدة هنا، القديمة بتتخفى تلقائيًا؛ الإعلان ده بيعرض صورة واحدة بس.</p>@endif
            </div>
        </section>
    @endforeach

    <style>
        #banners-page .bn-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; align-items: start; }
        #banners-page .bn-card { display: flex; flex-direction: column; gap: 10px; padding: 12px; border: 1px solid var(--sp-line); border-radius: 14px; background: var(--sp-surface); }
        #banners-page .bn-card.is-off .bn-image img { opacity: .45; }
        #banners-page .bn-image { aspect-ratio: 16 / 9; border-radius: 10px; overflow: hidden; background: var(--sp-soft); display: flex; align-items: center; justify-content: center; }
        #banners-page .bn-image img { width: 100%; height: 100%; object-fit: cover; }
        #banners-page .bn-info { display: grid; gap: 6px; min-width: 0; }
        #banners-page .bn-edit > summary { cursor: pointer; font-weight: 700; font-size: 13px; color: var(--sp-primary); list-style: none; }
        #banners-page .bn-edit > summary::-webkit-details-marker { display: none; }
        #banners-page .bn-edit > summary:focus-visible { outline: 2px solid var(--sp-primary); outline-offset: 2px; border-radius: 6px; }
        #banners-page .bn-add { border-style: dashed; }
        #banners-page .bn-drop { aspect-ratio: 16 / 9; margin: 0; border-radius: 10px; background: var(--sp-soft); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; cursor: pointer; color: var(--sp-primary); text-align: center; padding: 8px; }
        #banners-page .bn-drop i { font-size: 26px; line-height: 1; }
        #banners-page .bn-drop span { font-size: 12px; color: var(--sp-muted); overflow-wrap: anywhere; }
        #banners-page .bn-drop:focus-within { outline: 2px solid var(--sp-primary); outline-offset: 2px; }
    </style>
</div>
@endsection
@push('script')
<script>
(function () {
    var page = document.getElementById('banners-page');
    if (!page) return;
    page.querySelectorAll('[data-file-input]').forEach(function (input) {
        input.addEventListener('change', function () {
            var label = input.closest('.bn-drop').querySelector('[data-file-name]');
            label.textContent = input.files.length ? input.files[0].name : 'اختار صورة من جهازك';
        });
    });
    page.querySelectorAll('[data-confirm-delete]').forEach(function (form) {
        form.addEventListener('submit', function (e) { if (!window.confirm('تمسح الصورة دي نهائيًا؟')) e.preventDefault(); });
    });
})();
</script>
@endpush
