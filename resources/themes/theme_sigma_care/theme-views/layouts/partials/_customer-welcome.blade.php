@if(session()->pull('customer_welcome') && auth('customer')->check())
    @php
        $welcomeName = trim((string) (auth('customer')->user()->f_name ?? ''));
    @endphp
    @include('partials._welcome-dialog', [
        'welcomeTitle' => 'أهلاً بك'.($welcomeName !== '' ? ' يا '.$welcomeName : '').' في سيجما كير',
        'welcomeSubtitle' => 'تم إنشاء حسابك بنجاح',
        'welcomeBody' => 'سعداء بانضمامك إلينا. تصفّح المستلزمات والأجهزة الطبية من تجار موثوقين، وتابع طلباتك ومحفظتك من حسابك في أي وقت.',
        'welcomeSteps' => [],
        'welcomeButton' => 'ابدأ التسوق',
    ])
@endif
