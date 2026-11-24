@extends('layouts.admin.app')
@section('title', 'الشروط والأحكام وسياسة الخصوصية')
@section('content')
@include('admin-views.partials._sigma-pages-style')
@php
    $legal = [
        'terms-and-conditions' => ['الشروط والأحكام', 'fi-rr-document-signed', 'القواعد اللي العميل والتاجر بيوافقوا عليها وهما بيسجّلوا ويشتروا.'],
        'privacy-policy' => ['سياسة الخصوصية', 'fi-rr-shield-check', 'إزاي الموقع بيجمع بيانات الناس وبيستخدمها وبيحميها.'],
    ];
@endphp
<main class="content container-fluid sp-page" id="legal-page" dir="rtl">
    <div class="sp-head">
        <div>
            <h1>الشروط والأحكام وسياسة الخصوصية</h1>
            <p>الصفحتين دول بيظهروا للعملاء والتجار في الموقع والتطبيق، وبيتعرضوا وقت التسجيل. عدّل النص العربي والإنجليزي من «تعديل»، وشوف شكلها للعميل من «معاينة».</p>
        </div>
    </div>

    <div class="lg-grid">
        @foreach($legal as $slug => [$label, $icon, $about])
            @php
                $page = $pages->get($slug);
                $text = $page ? trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $page->description)))) : '';
                $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));
            @endphp
            <article class="sp-surface lg-card">
                <header>
                    <div class="d-flex align-items-center gap-3">
                        <span class="lg-icon" aria-hidden="true"><i class="fi {{ $icon }}"></i></span>
                        <div><h2>{{ $label }}</h2><p>{{ $about }}</p></div>
                    </div>
                    @if($page)
                        <span class="sp-badge {{ $page->status ? 'is-ok' : 'is-warn' }}">{{ $page->status ? 'منشورة' : 'مش منشورة' }}</span>
                    @else
                        <span class="sp-badge is-bad">مش موجودة</span>
                    @endif
                </header>
                <div class="sp-body">
                    @if($page)
                        <blockquote class="lg-excerpt">{{ $text !== '' ? \Illuminate\Support\Str::limit($text, 320) : 'الصفحة فاضية. اضغط «تعديل» واكتب المحتوى.' }}</blockquote>
                        <dl class="sp-specs mt-3">
                            <div><dt>آخر تعديل</dt><dd><bdi>{{ $page->updated_at?->format('Y/m/d') ?? '—' }}</bdi></dd></div>
                            <div><dt>طول النص</dt><dd>{{ number_format($words) }} كلمة</dd></div>
                        </dl>
                        <div class="sp-actions">
                            <a class="btn btn-primary" href="{{ route('admin.pages-and-media.update', ['slug' => $slug]) }}"><i class="fi fi-rr-pencil" aria-hidden="true"></i> تعديل</a>
                            <a class="btn btn-outline-primary" href="{{ route('business-page.view', ['slug' => $slug, 'source' => 'admin']) }}" target="_blank" rel="noopener"><i class="fi fi-rr-eye" aria-hidden="true"></i> معاينة</a>
                        </div>
                    @else
                        <p class="sp-hint">الصفحة دي لسه ما اتعملتش.</p>
                        <div class="sp-actions"><a class="btn btn-outline-primary" href="{{ route('admin.pages-and-media.list') }}">تجهيز صفحات المحتوى</a></div>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    <style>
        #legal-page .lg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; }
        #legal-page .lg-card { margin: 0; display: flex; flex-direction: column; }
        #legal-page .lg-card .sp-body { flex: 1; display: flex; flex-direction: column; }
        #legal-page .lg-card .sp-actions { margin-top: auto; padding-top: 16px; }
        #legal-page .lg-icon { width: 48px; height: 48px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; background: var(--sp-soft); color: var(--sp-primary); font-size: 22px; flex: 0 0 48px; }
        #legal-page .lg-icon i { line-height: 1; }
        #legal-page .lg-excerpt { margin: 0; padding: 14px 16px; border-inline-start: 3px solid var(--sp-line); background: color-mix(in srgb, var(--sp-soft) 50%, transparent); border-radius: 0 10px 10px 0; font-size: 14px; line-height: 1.9; color: var(--sp-muted); }
        @media (max-width: 575.98px) { #legal-page .lg-grid { grid-template-columns: 1fr; } }
    </style>
</main>
@endsection
