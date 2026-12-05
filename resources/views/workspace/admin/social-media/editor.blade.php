<div class="sm-editor" data-sm-editor data-sm-search-url="{{ route('admin.social-media.content.search', [], false) }}">
    <label for="sm-body-{{ $editorId }}">Post content</label>
    <div class="sm-editor-toolbar" role="group" aria-label="Post text formatting">
        @foreach(['undo'=>'Undo','redo'=>'Redo','bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','strike'=>'Strikethrough','heading'=>'Heading','bullets'=>'Bulleted list','numbers'=>'Numbered list','checklist'=>'Checklist','quote'=>'Quote','indent'=>'Indent text','divider'=>'Divider','link'=>'Insert link','hashtag'=>'Hashtag','upper'=>'Uppercase','lower'=>'Lowercase','trim'=>'Clean extra spaces','selectall'=>'Select all','copy'=>'Copy text','clear'=>'Clear selected styling'] as $action=>$caption)
            <button type="button" class="sm-button sm-tool sm-tool-{{ $action }}" data-sm-format="{{ $action }}" title="{{ $caption }}" aria-label="{{ $caption }}">@include('workspace.admin.social-media.tool-icon',['tool'=>$action])</button>
        @endforeach
        <details class="sm-emoji-menu"><summary class="sm-button sm-tool" title="Insert emoji" aria-label="Insert emoji">@include('workspace.admin.social-media.tool-icon',['tool'=>'emoji'])</summary>
            <div class="sm-emoji-options" role="group" aria-label="Choose emoji">@foreach(['🎓','📚','📝','✅','✨','🎉','💡','📢','🚀','👉','🇰🇭','⭐','❤️','📌','🔗','🎯','👋','💬','📅','🏆'] as $emoji)<button type="button" class="sm-button" data-sm-emoji-value="{{ $emoji }}" aria-label="Insert {{ $emoji }}">{{ $emoji }}</button>@endforeach</div>
        </details>
    </div>
    <textarea id="sm-body-{{ $editorId }}" name="body" wrap="soft" rows="8" maxlength="3000" required placeholder="Share a LearnCambodia update…">{{ $editorBody }}</textarea>
    <div class="sm-editor-meta"><small data-sm-count>Maximum 3,000 characters</small><small data-sm-editor-notice role="status"></small></div>
    <small>Social posts use plain text. Optional Unicode styling works on supported Latin characters; links, hashtags and mentions stay readable. Use normal text for accessibility and Khmer or Chinese.</small>
    <details class="sm-content-picker" data-sm-picker>
        <summary><strong>Add LearnCambodia content</strong></summary>
        <div class="sm-content-filters">
            <label>Content type<select data-sm-content-type><option value="all">All content</option><option value="course">Courses</option><option value="quiz">Quizzes</option><option value="exam">Exams</option><option value="article">Articles</option><option value="assessment">Assessments (quizzes and exams)</option><option value="book">Books</option></select></label>
            <label>Search by title<input type="search" data-sm-content-query maxlength="100" placeholder="Search learning content…"></label>
            <button type="button" class="sm-button" data-sm-content-search>Search</button>
        </div>
        <small data-sm-content-status role="status">Search published learning content. Add an editable promotional post with public details, a call to action and a link. @if($editorId === 'compose') Supported featured images are attached automatically. @endif</small>
        <div class="sm-content-results" tabindex="0" aria-label="Content results"><table class="sm-content-table"><thead><tr><th scope="col">Content title</th><th scope="col">Type</th><th scope="col">Actions</th></tr></thead><tbody data-sm-content-results><tr><td colspan="3" class="sm-content-state">Open this panel to browse published content.</td></tr></tbody></table></div>
        <button type="button" class="sm-button" data-sm-content-more hidden>Load more</button>
    </details>
</div>
