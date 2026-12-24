@unless(config('social-publishing.enabled'))
    <p class="sm-notice" role="status">Live publishing is disabled. Drafts and verified Page connections are available; no posts will be sent until the server enables publishing.</p>
@endunless
@if($errors->any())
    <div class="sm-notice" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif
