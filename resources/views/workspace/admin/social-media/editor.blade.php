<div class="sm-editor" data-sm-editor data-sm-search-url="{{ route('admin.social-media.content.search') }}">
    <label for="sm-body-{{ $editorId }}">Post content</label>
    <div class="sm-editor-toolbar" role="group" aria-label="Post text formatting">
        @foreach(['undo'=>'Undo','redo'=>'Redo','bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','strike'=>'Strikethrough','heading'=>'Heading','bullets'=>'Bulleted list','numbers'=>'Numbered list','quote'=>'Quote','divider'=>'Divider','link'=>'Insert link','hashtag'=>'Hashtag','clear'=>'Clear selected styling'] as $action=>$caption)
            <button type="button" class="sm-button sm-tool sm-tool-{{ $action }}" data-sm-format="{{ $action }}" title="{{ $caption }}" aria-label="{{ $caption }}">{{ match($action) {'undo'=>'↶','redo'=>'↷','bold'=>'B','italic'=>'I','underline'=>'U','strike'=>'S','heading'=>'H','bullets'=>'• List','numbers'=>'1. List','quote'=>'❝','divider'=>'—','link'=>'Link','hashtag'=>'#','clear'=>'Clear',default=>$caption} }}</button>
        @endforeach
        <label class="sm-emoji"><span class="sm-sr-only">Insert emoji</span><select data-sm-emoji aria-label="Insert emoji"><option value="">Emoji</option>@foreach(['🎓','📚','📝','✅','✨','🎉','💡','📢','🚀','👉','🇰🇭'] as $emoji)<option value="{{ $emoji }}">{{ $emoji }}</option>@endforeach</select></label>
    </div>
    <textarea id="sm-body-{{ $editorId }}" name="body" rows="8" maxlength="3000" required placeholder="Share a LearnCambodia update…">{{ $editorBody }}</textarea>
    <div class="sm-editor-meta"><small data-sm-count>Maximum 3,000 characters</small><small data-sm-editor-notice role="status"></small></div>
    <small>Social posts use plain text. Styled characters are optional Unicode, not HTML; use normal text for accessibility and languages without styled equivalents.</small>
    <details class="sm-content-picker" data-sm-picker>
        <summary><strong>+ Add LearnCambodia content</strong></summary>
        <div class="sm-content-filters">
            <label>Content type<select data-sm-content-type><option value="all">All content</option><option value="course">Courses</option><option value="quiz">Quizzes</option><option value="exam">Exams</option><option value="article">Articles</option><option value="assessment">Assessments (quizzes and exams)</option><option value="book">Books</option></select></label>
            <label>Search by title<input type="search" data-sm-content-query maxlength="100" placeholder="Search learning content…"></label>
            <button type="button" class="sm-button" data-sm-content-search>Search</button>
        </div>
        <small data-sm-content-status role="status">Search published learning content. Add an editable promotional post with public details, a call to action and a link. @if($editorId === 'compose') Supported featured images are attached automatically. @endif</small>
        <div class="sm-content-results" data-sm-content-results aria-label="Content results"></div>
        <button type="button" class="sm-button" data-sm-content-more hidden>Load more</button>
    </details>
</div>
