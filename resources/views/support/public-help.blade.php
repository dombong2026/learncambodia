@extends('layouts.public')
@php
    $lang = app()->getLocale();
    $copy = [
        'en' => [
            'title' => 'Help Center',
            'intro' => 'Find answers about courses, assessments and your account.',
            'filters' => 'Filters',
            'reset' => 'Reset filters',
            'searchLabel' => 'Search help',
            'topic' => 'Topic',
            'all' => 'All topics',
            'sort' => 'Sort by',
            'az' => 'Title (A–Z)',
            'za' => 'Title (Z–A)',
            'newest' => 'Newest first',
            'search' => 'Search',
            'results' => 'Help Articles',
            'read' => 'Read article',
            'empty' => 'No articles found. Try a shorter search or reset the filters.',
            'contact' => 'Contact Support',
            'courses' => 'Courses & lessons',
            'practice' => 'Exams & quizzes',
            'membership' => 'Membership',
            'billing' => 'Payments & invoices',
            'support' => 'Account & support',
            'tools' => 'Using the site',
            'faq' => 'Frequently Asked Questions',
            'answer' => 'Read answer',
            'previous' => 'Previous',
            'next' => 'Next',
        ],
        'km' => [
            'title' => 'មជ្ឈមណ្ឌលជំនួយ',
            'intro' => 'ស្វែងរកចម្លើយអំពីវគ្គសិក្សា ការវាយតម្លៃ និងគណនីរបស់អ្នក។',
            'filters' => 'តម្រង',
            'reset' => 'កំណត់ឡើងវិញ',
            'searchLabel' => 'ស្វែងរកជំនួយ',
            'topic' => 'ប្រធានបទ',
            'all' => 'គ្រប់ប្រធានបទ',
            'sort' => 'តម្រៀបតាម',
            'az' => 'ចំណងជើង (A–Z)',
            'za' => 'ចំណងជើង (Z–A)',
            'newest' => 'ថ្មីបំផុតមុន',
            'search' => 'ស្វែងរក',
            'results' => 'អត្ថបទជំនួយ',
            'read' => 'អានអត្ថបទ',
            'empty' => 'រកមិនឃើញអត្ថបទទេ។ សូមប្រើពាក្យខ្លីជាងនេះ ឬកំណត់តម្រងឡើងវិញ។',
            'contact' => 'ទាក់ទងផ្នែកជំនួយ',
            'courses' => 'វគ្គសិក្សា និងមេរៀន',
            'practice' => 'ការប្រឡង និងកម្រងសំណួរ',
            'membership' => 'សមាជិកភាព',
            'billing' => 'ការទូទាត់ និងវិក្កយបត្រ',
            'support' => 'គណនី និងជំនួយ',
            'tools' => 'ការប្រើប្រាស់គេហទំព័រ',
            'faq' => 'សំណួរដែលសួរញឹកញាប់',
            'answer' => 'អានចម្លើយ',
            'previous' => 'មុន',
            'next' => 'បន្ទាប់',
        ],
        'zh' => [
            'title' => '帮助中心',
            'intro' => '查找有关课程、测评和账户的解答。',
            'filters' => '筛选',
            'reset' => '重置筛选',
            'searchLabel' => '搜索帮助',
            'topic' => '主题',
            'all' => '全部主题',
            'sort' => '排序方式',
            'az' => '标题 (A–Z)',
            'za' => '标题 (Z–A)',
            'newest' => '最新优先',
            'search' => '搜索',
            'results' => '帮助文章',
            'read' => '阅读文章',
            'empty' => '未找到文章。请缩短关键词或重置筛选。',
            'contact' => '联系支持团队',
            'courses' => '课程与学习',
            'practice' => '考试与测验',
            'membership' => '会员服务',
            'billing' => '付款与发票',
            'support' => '账户与支持',
            'tools' => '网站使用',
            'faq' => '常见问题',
            'answer' => '查看答案',
            'previous' => '上一页',
            'next' => '下一页',
        ],
    ];
    $hc = $copy[$lang] ?? $copy['en'];
    $topics = ['courses'=>$hc['courses'],'practice'=>$hc['practice'],'membership'=>$hc['membership'],'billing'=>$hc['billing'],'support'=>$hc['support'],'tools'=>$hc['tools']];
    $icons = [
        'courses'=>'M12 6Q7 3 2 5V19Q7 17 12 20Q17 17 22 19V5Q17 3 12 6V20',
        'practice'=>'M9 5H5V22H19V5H15M9 3H15V7H9ZM8 14L11 17L16 11',
        'membership'=>'M2 5H22V19H2ZM6 10H10M6 14H13M17 10V14',
        'billing'=>'M5 2L8 4L12 2L16 4L19 2V22L16 20L12 22L8 20L5 22ZM9 9H15M9 14H13',
        'support'=>'M3 14V12A9 9 0 0 1 21 12V17Q21 21 13 21M3 12H7V18H3ZM21 12H17V18H21Z',
        'tools'=>'M3 3H10V10H3ZM14 3H21V10H14ZM3 14H10V21H3ZM14 14H21V21H14Z',
    ];
    $reset = request()->fullUrlWithoutQuery(['q','topic','sort','page']);
@endphp
@section('title',$hc['title'])
@push('public_styles')
<style>
.hc-wrap{--edge:#dce3de;--paper:#fff;--ink:#19372f;--muted:#50635f;--action:#245d48;--tint:#e7f4ed;--badge:#fbefd6;--gold:#80551a;padding-block:3.25rem;display:grid;grid-template-columns:minmax(0,1fr);gap:1.6rem;color:var(--ink)}
.dark .hc-wrap{--edge:#40574e;--paper:#21362e;--ink:#f3faf4;--muted:#c1d3ca;--action:#b9e2af;--tint:#304d40;--badge:#48391c;--gold:#ffda8e}
.hc-form,.hc-card{background:var(--paper);border:1px solid var(--edge);border-radius:1.2rem;box-shadow:0 3px 10px #132f2406}
.hc-form{padding:1.25rem;align-self:start}
.hc-row{display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap}
.hc-wrap h2{font-weight:850;font-size:1.45rem;line-height:1.5}
.hc-form h2{font-size:1.125rem}
.hc-form a,.hc-nav a{font-size:.85rem;font-weight:700;color:var(--action)}
.hc-form label{display:block;font-weight:700;font-size:.9rem;margin-top:1.15rem}
.hc-form :is(input,select,button){display:block;width:100%;min-height:2.8rem;padding:.65rem;border-radius:.75rem;background:var(--paper);border:1px solid var(--edge);color:inherit;font-size:.94rem;margin-top:.4rem;font-weight:400}
.hc-form button{background:var(--action);color:var(--paper);font-weight:750;cursor:pointer;margin-top:1.35rem}
.hc-count{background:var(--badge);color:var(--gold);padding:.35rem .85rem;border-radius:2rem;font-size:.85rem;font-weight:700}
.hc-grid{display:grid;gap:1.2rem;grid-template-columns:minmax(0,1fr);margin:1.3rem 0 2rem}
.hc-card{display:flex;flex-direction:column;padding:clamp(1.15rem,2vw,1.65rem);overflow-wrap:anywhere;transition:border-color .18s,box-shadow .18s}
.hc-card:hover{border-color:var(--action);box-shadow:0 7px 22px #162c2210}
.hc-wrap :focus-visible{outline:3px solid var(--action);outline-offset:3px}
.hc-tag,.hc-read{display:flex;align-items:center;gap:.65rem;color:var(--action);font-weight:700;font-size:.875rem}
.hc-tag svg{width:2.5rem;height:2.5rem;padding:.6rem;border-radius:.8rem;background:var(--tint)}
.hc-card h3{font-size:1.16rem;line-height:1.5;font-weight:800;margin:.95rem 0 .4rem;color:var(--ink)}
.hc-card p{color:var(--muted);font-size:1rem;line-height:1.7;margin-bottom:1.3rem}
.hc-read{margin-top:auto;border-top:1px solid var(--edge);padding-top:1rem;justify-content:space-between}
.hc-nav a{padding:.65rem 1rem;border:1px solid var(--edge);border-radius:.75rem}
@media(min-width:44rem){.hc-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(min-width:60rem){.hc-wrap{grid-template-columns:14rem minmax(0,1fr)}}
@media(max-width:44rem){.hc-wrap{padding-block:1.5rem}.hc-form :is(select,input){font-size:1rem}}
</style>
@endpush
@section('content')
<section class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
    <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Learn Cambodia</p>
    <h1 class="mt-3 text-4xl sm:text-5xl font-black">{{ $hc['title'] }}</h1>
    <p class="mt-3 text-sm text-slate-500">{{ $hc['intro'] }}</p>
</section>
<div class="hc-wrap mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <form class="hc-form" role="search" method="get" action="{{ request()->url() }}">
        <input type="hidden" name="lang" value="{{ $lang }}">
        <div class="hc-row"><h2>{{ $hc['filters'] }}</h2><a href="{{ $reset }}">{{ $hc['reset'] }}</a></div>
        <label for="help-search">{{ $hc['searchLabel'] }}</label>
        <input id="help-search" type="search" name="q" maxlength="80" value="{{ $query }}">
        <label for="hc-topic">{{ $hc['topic'] }}</label>
        <select id="hc-topic" name="topic">
            <option value="">{{ $hc['all'] }}</option>
            @foreach($topics as $key=>$label)
                <option value="{{ $key }}" @selected($key===$topic)>{{ $label }}</option>
            @endforeach
        </select>
        <label for="hc-sort">{{ $hc['sort'] }}</label>
        <select id="hc-sort" name="sort">
            @foreach(['az'=>$hc['az'],'za'=>$hc['za'],'newest'=>$hc['newest']] as $key=>$label)
                <option value="{{ $key }}" @selected($key===$sort)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit">{{ $hc['search'] }}</button>
    </form>
    <div class="hc-results">
        <div class="hc-row"><h2>{{ $hc['results'] }}</h2>
            <span class="hc-count">{{ match($lang) {
                'km'=>'អត្ថបទ '.$articles->total(),
                'zh'=>$articles->total().' 篇文章',
                default=>$articles->total().($articles->total()===1?' article':' articles'),
            } }}</span>
        </div>
        <div class="hc-grid">
            @forelse($articles as $article)
                @php($tag = $topicOf($article->title))
                <a class="hc-card" href="{{ route('help.show',['kind'=>'articles','entry'=>$article->slug,'lang'=>$lang]) }}">
                    <span class="hc-tag">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $icons[$tag] }}"/></svg>
                        {{ $topics[$tag] }}
                    </span>
                    <h3>{{ $article->title }}</h3>
                    <p>{{ $article->summary }}</p>
                    <span class="hc-read">{{ $hc['read'] }}<svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12H20M13 5L20 12L13 19"/></svg></span>
                </a>
            @empty
                <p>{{ $hc['empty'] }}</p>
            @endforelse
        </div>
        @if($articles->hasPages())
            <nav class="hc-row hc-nav" aria-label="{{ $hc['results'] }}">
                @if($articles->previousPageUrl())
                    <a rel="prev" href="{{ $articles->previousPageUrl() }}">← {{ $hc['previous'] }}</a>
                @endif
                <span>{{ $articles->currentPage() }} / {{ $articles->lastPage() }}</span>
                @if($articles->nextPageUrl())
                    <a rel="next" href="{{ $articles->nextPageUrl() }}">{{ $hc['next'] }} →</a>
                @endif
            </nav>
        @endif
        @if($faqs->isNotEmpty())
            <h2 class="mt-8">{{ $hc['faq'] }}</h2>
            <div class="hc-grid">
                @foreach($faqs as $faq)
                    <a class="hc-card" href="{{ route('help.show',['kind'=>'faqs','entry'=>$faq->slug,'lang'=>$lang]) }}">
                        <h3>{{ $faq->title }}</h3><p>{{ $faq->summary }}</p><span class="hc-read">{{ $hc['answer'] }} →</span>
                    </a>
                @endforeach
            </div>
        @endif
        <a class="mt-8 inline-block rounded-xl bg-blue-700 px-6 py-3 text-sm font-bold text-white" href="{{ route('information.show',['page'=>'contact','lang'=>$lang]) }}">{{ $hc['contact'] }}</a>
    </div>
</div>
@endsection
