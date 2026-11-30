@props(['items', 'isQuiz'])
@if($items->isNotEmpty())
    <section class="lc-detail-related border-t border-slate-200 bg-white py-10 dark:border-slate-800 dark:bg-[#112a4a]">
        <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h2 class="text-2xl font-bold">{{ __('detail.related_assessments') }}</h2>
                <a class="font-semibold underline" href="{{ route($isQuiz ? 'assessments.quizzes' : 'assessments.exams') }}">{{ __($isQuiz ? 'detail.browse_quizzes' : 'detail.browse_exams') }}</a>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach($items as $item)
                    <x-learning-card :href="$item->publicUrl()" :title="$item->title" :icon="$isQuiz ? 'list-check' : 'clipboard-check'"
                        :image="$item->featured_kind === 'image' && $item->featuredMedia ? route('editor-media.show', $item->featuredMedia) : null"
                        :image-alt="$item->featured_alt ?? ''" :eyebrow="$item->type?->name"
                        :meta="\App\Support\LearningDuration::format($item->time_limit)" :action="__($isQuiz ? 'detail.quiz' : 'detail.exam')" />
                @endforeach
            </div>
        </div>
    </section>
@endif
