<section class="sm-panel">
            <div class="sm-heading"><h2>Compose post</h2><span>{{ $pages->contains(fn($page)=>$page->provider==='linkedin-member') ? 'Pages and profiles' : 'Social publishing' }}</span></div>
            <p class="sm-muted">Write an update, insert learning content links, add supported media, then review your destinations.</p>
            @if($connectedPages->isNotEmpty())
                <form id="sm-create-post" method="post" enctype="multipart/form-data" action="{{ route('admin.social-media.posts.store') }}" class="sm-form sm-create-form" data-sm-composer data-member-images="{{ config('social-publishing.linkedin_member_images_enabled') ? '1' : '0' }}" data-member-video="{{ config('social-publishing.linkedin_member_video_enabled') && config('social-publishing.scheduler_enabled') ? '1' : '0' }}">@csrf
                    <div class="sm-compose-main">
                    <fieldset class="sm-destinations"><legend>Publish to destinations</legend>
                        @foreach($connectedPages as $page)
                            <label class="sm-check"><input type="checkbox" name="page_ids[]" data-provider="{{ $page->provider }}" value="{{ $page->id }}" @checked(in_array($page->id, (array)old('page_ids',$defaultDestinations)))> {{ $page->destinationLabel() }} · {{ $page->name }}</label>
                        @endforeach
                    </fieldset>
                    <details><summary>Post templates and hashtag groups</summary>
                        <p class="sm-muted">Insert editable starter text or hashtags. Existing content is retained.</p>
                        <div class="sm-template-actions">
                            <button type="button" class="sm-button" data-sm-insert="New learning opportunity! Explore our courses and start learning today. https://learncambodia.com">Course announcement</button>
                            <button type="button" class="sm-button" data-sm-insert="Ready to test your knowledge? Try our practice quizzes and examinations. https://learncambodia.com">Quiz or exam announcement</button>
                            <button type="button" class="sm-button" data-sm-insert="Learning tip: Set a small, achievable study goal and practice consistently.">Learning tip</button>
                            <button type="button" class="sm-button" data-sm-insert="#LearnCambodia #Education #OnlineLearning #Cambodia">Education hashtags</button>
                            <button type="button" class="sm-button" data-sm-insert="#LearnEnglish #EnglishLearning #StudyTips">English hashtags</button>
                        </div>
                    </details>
                    @include('workspace.admin.social-media.editor', ['editorBody'=>old('body',''), 'editorId'=>'compose'])
                    <small data-sm-compose-notice role="status"></small>
                    @if($pages->contains(fn($page)=>$page->provider==='linkedin-member'))
                        <p class="sm-muted">{{ 'LinkedIn personal profiles accept text and links'.(config('social-publishing.linkedin_member_images_enabled') ? ', one photo' : '').(config('social-publishing.linkedin_member_video_enabled') && config('social-publishing.scheduler_enabled') ? ' or one MP4 video (up to 20 MB). Video posts wait for processing before publication.' : '. Video is not supported yet.').' Multiple photos are not supported.' }}</p>
                    @endif
                    </div>
                    <aside class="sm-compose-sidebar" aria-label="Post media attachments">
                    <div class="sm-heading"><h2>Post media</h2><span>Optional</span></div>
                    <div data-sm-featured class="sm-featured-area" aria-label="Selected featured images">
                        <div class="sm-heading"><h3>Featured image attachments</h3><small data-sm-featured-count>0 / 4</small></div>
                        <p class="sm-muted">Selected content covers attach automatically. Remove any unwanted cover. WebP covers convert on save.</p>
                        <div class="sm-featured-grid" data-sm-featured-items></div>
                        <div data-sm-featured-inputs>
                            @foreach($featuredSelections as $cover)
                                <input type="hidden" name="featured_refs[]" value="{{ $cover['ref'] }}" data-media-id="{{ $cover['media_id'] }}" data-preview="{{ $cover['preview_url'] }}" data-title="{{ $cover['title'] }}" data-mime="{{ $cover['mime'] }}">
                            @endforeach
                        </div>
                        <small data-sm-featured-notice role="status"></small>
                    </div>
                    <label>Photos (optional)<input type="file" name="photos[]" accept="image/jpeg,image/png" multiple><small>Up to four JPEG or PNG photos, 5 MB each, including featured images and Media Library selections.</small></label>
                    @if(\App\Support\AdminAccess::can(auth()->user(),'media'))
                        <section class="sm-library-panel" data-sm-library data-url="{{ route('admin.social-media.media.search') }}">
                        <h3>Media Library</h3>
                        <div class="sm-library-tools"><label class="sm-sr-only" for="sm-library-query">Search media</label><input id="sm-library-query" type="search" maxlength="100" placeholder="Search media by filename" data-sm-library-query><button type="button" class="sm-button" data-sm-library-search aria-label="Search Media Library" title="Search Media Library"><x-workspace-icon name="search"/></button></div>
                        <label>Media type<select data-sm-library-type><option value="photo">Photos</option><option value="video">Videos</option></select></label>
                        <small data-sm-library-status role="status">Choose from recent photos or search the library.</small>
                        <div class="sm-media-grid" data-sm-library-photos>
                            @foreach($media as $image)
                                <label class="sm-media-choice" data-media-row><img src="{{ route('editor-media.show',$image) }}" alt="" loading="lazy"><span><input type="checkbox" name="media_ids[]" value="{{ $image->id }}" @checked(in_array($image->id,(array)old('media_ids',[])))> {{ $image->original_name }}</span></label>
                            @endforeach
                        </div>
                        <div data-sm-library-videos hidden></div>
                        <button type="button" class="sm-button" data-sm-library-more>Browse more</button>
                        </section>
                    @endif
                    <label>Video (optional)<input type="file" name="video" accept="video/mp4"><small>One MP4 up to 20 MB, instead of photos.</small></label>
                    @if(\App\Support\AdminAccess::can(auth()->user(),'media'))
                        <label>Or select a video from Media Library<select name="video_media_id"><option value="">No video selected</option>@foreach($videos as $clip)<option value="{{ $clip->id }}" data-preview="{{ route('editor-media.show',$clip) }}" @selected((string)old('video_media_id') === (string)$clip->id)>{{ $clip->original_name }}</option>@endforeach</select></label>
                    @endif
                    <div class="sm-attachment-preview" data-sm-attachments aria-label="Selected attachments"></div>
                    <small data-sm-media-notice role="status"></small>
                    </aside>
                    <div class="sm-actions sm-compose-footer"><small>Maximum 3,000 characters. Nothing is sent when saving a draft.</small></div>
                </form>
            @else
                <div class="sm-empty">Connect an authorized Page to start composing.<a href="{{ route('admin.social-media.connect') }}" class="sm-button">Connect Page</a></div>
            @endif
        </section>
