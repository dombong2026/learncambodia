<section data-footer-editor class="mb-8 space-y-5">
    <input type="hidden" name="footer_settings_version" value="{{ $footerVersion }}">
    <div>
        <h2 class="text-lg font-extrabold">Footer columns</h2>
        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Edit all four columns, including headings, descriptions and menu links. The brand logo, heritage artwork and social sharing bar stay unchanged. Save keeps changes private. Go Live saves and publishes them immediately.</p>
        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Use internal paths starting with / or complete HTTP(S) URLs. Each row may contain one link or an optional second link. Up to 12 rows per column.</p>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-300 p-3 text-sm text-red-700 dark:text-red-300">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    @php
        $columns=old('footer_columns',$footerColumns);
        if (!is_array($columns) || !array_is_list($columns) || count($columns)!==4) $columns=$footerColumns;
        $inputClass='w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950';
        $scalar=fn($v)=>is_string($v)?$v:'';
    @endphp
    <div class="grid gap-5 xl:grid-cols-2">
        @foreach($columns as $i=>$column)
            @php
                $column=is_array($column)?$column:$footerColumns[$i];
                $links=is_array($column['links']??null)?array_values($column['links']):[];
            @endphp
            <fieldset data-footer-column class="min-w-0 rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                <legend class="px-2 text-sm font-bold">Column {{ $i+1 }} @if($i===0) · Brand @endif</legend>
                <label class="mb-3 block text-sm font-semibold">Heading @if($i===0)(optional)@endif
                    <input class="{{ $inputClass }}" name="footer_columns[{{ $i }}][title]" maxlength="100" @if($i>0) required @endif value="{{ $scalar($column['title']??'') }}">
                </label>
                <label class="mb-4 block text-sm font-semibold">Description (optional)
                    <textarea class="{{ $inputClass }}" name="footer_columns[{{ $i }}][description]" maxlength="300" rows="2">{{ $scalar($column['description']??'') }}</textarea>
                </label>
                <div data-footer-rows class="space-y-3">
                    @for($j=0;$j<\App\Support\FooterColumns::MAX_ROWS;$j++)
                        @php $link=is_array($links[$j]??null)?$links[$j]:[]; @endphp
                        <div data-footer-row data-index="{{ $j }}" class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <strong class="text-xs">Menu item <span data-footer-number>{{ $j+1 }}</span></strong>
                                <div class="flex gap-2 text-xs font-semibold">
                                    <button type="button" data-footer-action="up" aria-label="Move item up" hidden>↑ Up</button>
                                    <button type="button" data-footer-action="down" aria-label="Move item down" hidden>↓ Down</button>
                                    <button type="button" data-footer-action="remove" class="text-red-600 dark:text-red-300" hidden>Remove</button>
                                </div>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label class="text-xs font-semibold">Label<input class="{{ $inputClass }}" data-footer-field="label" name="footer_columns[{{ $i }}][links][{{ $j }}][label]" maxlength="100" value="{{ $scalar($link['label']??'') }}"></label>
                                <label class="text-xs font-semibold">Link URL<input class="{{ $inputClass }}" data-footer-field="url" name="footer_columns[{{ $i }}][links][{{ $j }}][url]" maxlength="2048" placeholder="/courses" value="{{ $scalar($link['url']??'') }}"></label>
                            </div>
                            <details class="mt-2" @if(!empty($link['label2']) || !empty($link['url2'])) open @endif>
                                <summary class="cursor-pointer text-xs font-semibold">Optional second link</summary>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <label class="text-xs font-semibold">Second label<input class="{{ $inputClass }}" data-footer-field="label2" name="footer_columns[{{ $i }}][links][{{ $j }}][label2]" maxlength="100" value="{{ $scalar($link['label2']??'') }}"></label>
                                    <label class="text-xs font-semibold">Second URL<input class="{{ $inputClass }}" data-footer-field="url2" name="footer_columns[{{ $i }}][links][{{ $j }}][url2]" maxlength="2048" value="{{ $scalar($link['url2']??'') }}"></label>
                                </div>
                            </details>
                        </div>
                    @endfor
                </div>
                <button type="button" data-footer-add class="mt-3 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" hidden>+ Add menu item</button>
            </fieldset>
        @endforeach
    </div>
</section>
