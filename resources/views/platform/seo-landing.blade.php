@extends('layouts.platform')

@section('title', $page['title'])
@section('meta_description', $page['meta_description'])
@section('meta_keywords', $page['meta_keywords'])
@section('og_title', $page['title'])
@section('og_description', $page['meta_description'])

@push('head_schema')
<script type="application/ld+json">
{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>
@endpush

@section('content')
<!-- Breadcrumb & Hero Section -->
<section class="py-10 md:py-16 relative overflow-hidden bg-grid-pattern">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <!-- Breadcrumb -->
        <nav aria-label="Breadcrumb" class="mb-8 flex items-center justify-center md:justify-start gap-2 text-xs sm:text-sm text-gray-400">
            <a href="{{ route('main.home') }}" class="hover:text-white transition-colors">الرئيسية</a>
            <i class="fa-solid fa-chevron-left text-[10px] text-brand-400"></i>
            <span class="text-brand-300 font-semibold">{{ $page['short_title'] }}</span>
        </nav>

        <!-- Hero Copy -->
        <div class="text-center max-w-4xl mx-auto space-y-6">
            <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-brand-500/15 border border-brand-500/30 text-brand-300 text-xs sm:text-sm font-bold">
                {{ $page['badge'] }}
            </span>

            <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight text-white leading-[1.35]">
                {!! $page['h1'] !!}
            </h1>

            <p class="text-base sm:text-lg text-gray-300 leading-relaxed max-w-3xl mx-auto">
                {{ $page['subtitle'] }}
            </p>

            <!-- Hero CTAs -->
            <div class="flex flex-col sm:flex-row items-center justify-center gap-4 pt-2">
                <a href="{{ $registerUrl }}" class="w-full sm:w-auto px-8 py-4 rounded-2xl font-black text-base text-white bg-gradient-to-r from-brand-600 via-indigo-600 to-pink-600 hover:from-brand-500 hover:to-pink-500 shadow-xl shadow-brand-500/30 hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2.5">
                    <i class="fa-solid fa-rocket"></i>
                    <span>أنشئ متجرك الآن مجاناً</span>
                </a>
                <a href="{{ route('platform.pricing') }}" class="w-full sm:w-auto px-8 py-4 rounded-2xl font-bold text-base text-gray-200 bg-dark-card hover:bg-white/10 border border-white/15 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-tags text-amber-400"></i>
                    <span>عرض جميع الباقات والأسعار</span>
                </a>
            </div>
        </div>

        <!-- Highlights Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mt-12">
            @foreach($page['highlights'] as $item)
                <div class="glass-card rounded-2xl p-5 sm:p-6 text-center border-white/10">
                    <div class="text-2xl sm:text-3xl font-black text-gradient-primary mb-1.5">{{ $item['value'] }}</div>
                    <div class="text-xs sm:text-sm font-semibold text-gray-300">{{ $item['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- Comparison Table Section -->
<section class="py-12 md:py-16 relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-10 space-y-3">
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white">
                {{ $page['comparison_title'] }}
            </h2>
            <p class="text-sm sm:text-base text-gray-400">
                مقارنة عملية واضحة تساعدك تختار الأنسب لمبيعاتك وأرباحك في السوق المصري.
            </p>
        </div>

        <div class="glass-card rounded-3xl border border-white/10 overflow-hidden shadow-2xl">
            <div class="overflow-x-auto">
                <table class="w-full text-right border-collapse min-w-[640px]">
                    <thead>
                        <tr class="border-b border-white/10 bg-white/[0.03]">
                            @foreach($page['comparison_headers'] as $colIdx => $header)
                                <th class="px-5 py-4 text-xs sm:text-sm font-black whitespace-nowrap {{ $colIdx === 1 ? 'bg-brand-600/20 text-brand-300 border-x border-brand-500/20' : 'text-white' }}">
                                    @if($colIdx === 1)
                                        <span class="inline-flex items-center gap-1.5">
                                            <i class="fa-solid fa-crown text-amber-400 text-xs"></i>
                                            {{ $header }}
                                        </span>
                                    @else
                                        {{ $header }}
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5 text-xs sm:text-sm">
                        @foreach($page['comparison_rows'] as $row)
                            <tr class="hover:bg-white/[0.02] transition-colors">
                                @foreach($row as $colIdx => $cell)
                                    <td class="px-5 py-4 leading-relaxed {{ $colIdx === 0 ? 'font-bold text-white' : ($colIdx === 1 ? 'bg-brand-500/10 text-emerald-300 font-semibold border-x border-brand-500/15' : 'text-gray-300') }}">
                                        @if($colIdx === 1)
                                            <span class="inline-flex items-start gap-2">
                                                <i class="fa-solid fa-circle-check text-emerald-400 mt-1 shrink-0 text-xs"></i>
                                                <span>{{ $cell }}</span>
                                            </span>
                                        @else
                                            {{ $cell }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- Benefits Grid Section -->
<section class="py-12 md:py-16 relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-12 space-y-3">
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white">
                أبرز المميزات التي تحصل عليها مع فاست أوردر
            </h2>
            <p class="text-sm sm:text-base text-gray-400">
                كل الأدوات التي يحتاجها التاجر المصري جاهزة داخل لوحة تحكم واحدة بدون إضافات مدفوعة.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 sm:gap-8">
            @foreach($page['benefits'] as $benefit)
                <div class="glass-card glass-card-hover rounded-3xl p-7 sm:p-8 border border-white/10">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-brand-600 to-pink-600 flex items-center justify-center text-white text-xl mb-5 shadow-lg shadow-brand-500/20">
                        <i class="fa-solid {{ $benefit['icon'] }}"></i>
                    </div>
                    <h3 class="text-xl font-bold text-white mb-3">{{ $benefit['title'] }}</h3>
                    <p class="text-sm sm:text-base text-gray-300 leading-relaxed">{{ $benefit['desc'] }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- Quick EGP Pricing Strip -->
<section class="py-12 md:py-16 relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-10 space-y-3">
            <span class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-amber-500/15 border border-amber-500/30 text-amber-300 text-xs font-bold">
                <i class="fa-solid fa-tag"></i> أسعار شفافة بالجنيه المصري — 0% عمولة
            </span>
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white">
                اختار الباقة اللي تناسب حجم مبيعاتك
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Pay Per Order -->
            <div class="glass-card rounded-3xl p-7 border border-white/10 flex flex-col justify-between">
                <div>
                    <span class="inline-block px-3 py-1 rounded-full bg-white/10 text-brand-300 text-xs font-bold mb-4">الأكثر مرونة للمبتدئين</span>
                    <h3 class="text-xl font-black text-white mb-2">باقة الدفع على الطلب</h3>
                    <div class="flex items-baseline gap-2 mb-4">
                        <span class="text-4xl font-black text-white">2</span>
                        <span class="text-sm font-bold text-brand-400">ج.م / لكل أوردر مفتوح</span>
                    </div>
                    <p class="text-sm text-gray-300 leading-relaxed mb-6">
                        بدون أي اشتراك شهري ثابت! اشحن محفظتك بفودافون كاش أو إنستاباي وادفع فقط عند استلام طلب جديد.
                    </p>
                </div>
                <a href="{{ $registerUrl }}?plan=commission" class="w-full py-3.5 rounded-xl font-bold text-center text-sm text-white bg-white/10 hover:bg-white/15 border border-white/15 transition-all">
                    ابدأ بباقة الـ 2 جنيه الآن
                </a>
            </div>

            <!-- Monthly Unlimited -->
            <div class="glass-card rounded-3xl p-7 border-2 border-brand-500 shadow-2xl shadow-brand-500/20 flex flex-col justify-between relative">
                <div>
                    <span class="inline-block px-3 py-1 rounded-full bg-gradient-to-r from-brand-600 to-pink-600 text-white text-xs font-bold mb-4">★ الأكثر طلباً للمتاجر النشطة</span>
                    <h3 class="text-xl font-black text-white mb-2">الباقة الشهرية الشاملة</h3>
                    <div class="flex items-baseline gap-2 mb-4">
                        <span class="text-4xl font-black text-white">500</span>
                        <span class="text-sm font-bold text-brand-400">ج.م / شهرياً (أوردرات غير محدودة)</span>
                    </div>
                    <p class="text-sm text-gray-300 leading-relaxed mb-6">
                        فتح ومعاينة غير محدودة لجميع الأوردرات والمنتجات بدون خصم 2ج وبدون أي عمولة، مع دعم فني VIP.
                    </p>
                </div>
                <a href="{{ $registerUrl }}?plan=monthly" class="w-full py-3.5 rounded-xl font-black text-center text-sm text-white bg-gradient-to-r from-brand-600 via-indigo-600 to-pink-600 hover:from-brand-500 hover:to-pink-500 shadow-lg shadow-brand-500/30 transition-all">
                    اشترك في الباقة الشهرية
                </a>
            </div>

            <!-- Yearly Unlimited -->
            <div class="glass-card rounded-3xl p-7 border border-white/10 flex flex-col justify-between">
                <div>
                    <span class="inline-block px-3 py-1 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 text-xs font-bold mb-4">👑 وفّر شهرين كاملين</span>
                    <h3 class="text-xl font-black text-white mb-2">الباقة السنوية</h3>
                    <div class="flex items-baseline gap-2 mb-4">
                        <span class="text-4xl font-black text-white">5,000</span>
                        <span class="text-sm font-bold text-brand-400">ج.م / سنوياً (~416ج/شهر)</span>
                    </div>
                    <p class="text-sm text-gray-300 leading-relaxed mb-6">
                        وفّر 1,000 ج.م سنوياً مع أوردرات غير محدودة، ربط دومين خاص بشهادة SSL، وأولوية دعم وتحديثات.
                    </p>
                </div>
                <a href="{{ $registerUrl }}?plan=yearly" class="w-full py-3.5 rounded-xl font-bold text-center text-sm text-white bg-white/10 hover:bg-white/15 border border-white/15 transition-all">
                    اشترك سنوياً ووفر شهرين
                </a>
            </div>
        </div>
    </div>
</section>

<!-- FAQ Accordion Section -->
<section class="py-12 md:py-16 relative" x-data="{ openFaq: 0 }">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-10 space-y-3">
            <h2 class="text-2xl sm:text-3xl font-black text-white">الأسئلة الشائعة</h2>
            <p class="text-sm sm:text-base text-gray-400">إجابات مباشرة وواضحة على أهم استفسارات التجار.</p>
        </div>

        <div class="space-y-4">
            @foreach($page['faqs'] as $idx => $faq)
                <div class="glass-card rounded-2xl border border-white/10 overflow-hidden">
                    <button type="button" @click="openFaq = (openFaq === {{ $idx }} ? null : {{ $idx }})"
                            class="w-full px-6 py-5 flex items-center justify-between gap-4 text-right focus:outline-none">
                        <span class="text-base sm:text-lg font-bold text-white">{{ $faq['q'] }}</span>
                        <span class="w-8 h-8 rounded-full bg-white/5 flex items-center justify-center text-gray-300 shrink-0 transition-transform duration-200"
                              :class="openFaq === {{ $idx }} ? 'rotate-180 bg-brand-600 text-white' : ''">
                            <i class="fa-solid fa-chevron-down text-xs"></i>
                        </span>
                    </button>
                    <div x-show="openFaq === {{ $idx }}" class="px-6 pb-5 pt-2 text-sm sm:text-base text-gray-300 leading-relaxed border-t border-white/5">
                        {{ $faq['a'] }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<!-- Related Guides Internal Linking Section -->
<section class="py-12 relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-xl sm:text-2xl font-black text-white mb-6 text-center md:text-right">
            مقارنات وأدلة أخرى تهمك قبل إنشاء متجرك
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach($relatedPages as $rel)
                <a href="{{ $rel['url'] }}" class="glass-card glass-card-hover rounded-2xl p-5 border border-white/10 block group">
                    <div class="w-10 h-10 rounded-xl bg-brand-500/15 text-brand-400 flex items-center justify-center mb-4 group-hover:bg-brand-600 group-hover:text-white transition-colors">
                        <i class="fa-solid {{ $rel['icon'] }}"></i>
                    </div>
                    <h3 class="text-base font-bold text-white mb-2 group-hover:text-brand-300 transition-colors">{{ $rel['short_title'] }}</h3>
                    <p class="text-xs text-gray-400 leading-relaxed">{{ $rel['short_desc'] }}</p>
                </a>
            @endforeach
        </div>
    </div>
</section>

<!-- Final Conversion CTA -->
<section class="py-12 md:py-16 relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="rounded-3xl bg-gradient-to-r from-brand-900 via-indigo-900 to-pink-900 border border-brand-500/40 p-8 sm:p-14 text-center relative overflow-hidden shadow-2xl">
            <div class="relative z-10 max-w-3xl mx-auto space-y-5">
                <h2 class="text-2xl sm:text-4xl font-black text-white">
                    جاهز تبدأ متجرك الإلكتروني على فاست أوردر النهاردة؟
                </h2>
                <p class="text-sm sm:text-lg text-gray-200 leading-relaxed">
                    سجل في أقل من دقيقة بدون فيزا، أو تواصل معنا لنقل متجرك الحالي مجاناً خلال 24 ساعة بدون توقف إعلاناتك.
                </p>
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4 pt-2">
                    <a href="{{ $registerUrl }}" class="w-full sm:w-auto px-9 py-4 rounded-2xl font-black text-base text-dark-bg bg-white hover:bg-gray-100 shadow-xl transition-all flex items-center justify-center gap-2">
                        <span>ابدأ متجرك الآن مجاناً</span>
                        <i class="fa-solid fa-arrow-left text-brand-600"></i>
                    </a>
                    <a href="{{ $whatsappContact?->action_url ?? route('main.contact') }}" target="_blank" rel="noopener noreferrer" class="w-full sm:w-auto px-8 py-4 rounded-2xl font-bold text-base text-white bg-emerald-600 hover:bg-emerald-500 transition-all flex items-center justify-center gap-2">
                        <i class="fa-brands fa-whatsapp text-xl"></i>
                        <span>تواصل لنقل متجرك مجاناً</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
