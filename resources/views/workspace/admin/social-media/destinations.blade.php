<section class="sm-panel">
            <div class="sm-heading"><h2>Connected destinations</h2><a href="{{ route('admin.social-media.connect') }}" class="sm-link">Manage connections</a></div>
            @forelse($pages as $page)
                <div class="sm-page">
                    <span class="sm-provider" data-provider="{{ $page->provider }}" aria-label="{{ $page->destinationLabel() }}">{{ $page->provider === 'facebook' ? 'f' : 'in' }}</span>
                    <div class="sm-page-info"><strong>{{ $page->name }}</strong><small>{{ $page->destinationLabel() }} @if($page->provider!=='linkedin-member') · {{ $page->page_id }} @endif</small><small>{{ $page->connected() ? 'Saved connection · remote access not currently checked' : ($page->token_expires_at?->isPast() ? 'Connection expired' : 'Disconnected') }}</small></div>
                    @if($page->connected())
                        <div class="sm-connection-health">
                            <small>Last verified: {{ $page->verified_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia)</small>
                            @if($page->token_expires_at)
                                <small>Token expiry: {{ $page->token_expires_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia)</small>
                                @if($page->token_expires_at->lte(now()->addDays(7)))<span class="sm-queue-warning">Expires within 7 days · reconnect soon</span>@endif
                            @else
                                <small>Token expiry unknown · provider verification required at delivery</small>
                            @endif
                        </div>
                    @endif
                    <div class="sm-actions">
                        @if(\App\Support\SocialPageOAuth::available($page->provider))
                            <form method="post" action="{{ route('admin.social-media.oauth.start',$page->provider) }}">@csrf
                                <button type="submit" class="sm-button sm-primary">Reconnect with {{ $page->provider==='facebook' ? 'Facebook' : 'LinkedIn' }}</button>
                            </form>
                        @elseif($page->provider!=='linkedin-member')
                            <a class="sm-button" href="{{ route('admin.social-media.connect',['provider'=>$page->provider,'page_id'=>$page->page_id]) }}">Reconnect</a>
                            <small>{{ $page->provider==='facebook' ? 'Discover Pages with a fresh User Access Token.' : 'Native authorization is not configured.' }}</small>
                        @else
                            <small>Configure LinkedIn personal profile OAuth to reconnect.</small>
                        @endif
                        @if($page->connected())
                            <form action="{{ route('admin.social-media.pages.disconnect',$page) }}" method="post">@csrf @method('DELETE')
                                <button type="submit" class="sm-button">Disconnect</button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="sm-muted">No Pages connected. Connect a Page or your LinkedIn personal profile.</p>
            @endforelse
        </section>
