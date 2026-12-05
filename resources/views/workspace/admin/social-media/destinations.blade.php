<section class="sm-panel sm-destination-panel">
    <div class="sm-destination-heading">
        <div><h2>Connected destinations</h2><small>{{ $pages->total() }} saved destination(s) · All dates in Cambodia time</small></div>
        <form class="sm-destination-page-size" method="get" action="{{ route('admin.social-media.destinations') }}">
            @if(is_string(request()->query('lang')))<input type="hidden" name="lang" value="{{ request()->query('lang') }}">@endif
            <label for="sm-destination-size">Rows per page</label>
            <select name="per_page" id="sm-destination-size">
                @foreach([5,10,25,50] as $size)<option value="{{ $size }}" @selected($pages->perPage()===$size)>{{ $size }}</option>@endforeach
            </select>
            <button class="sm-button" type="submit">Apply</button>
        </form>
    </div>
    <div class="sm-destination-scroll" role="region" aria-label="Connected destinations table" tabindex="0">
        <table class="sm-destination-table">
            <caption class="sm-sr-only">Saved social destinations and connection health</caption>
            <thead><tr><th scope="col">No.</th><th scope="col">Destination</th><th scope="col">Status</th><th scope="col">Last verified</th><th scope="col">Token expiry</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            @forelse($pages as $page)
                @php
                    $connected = $page->connected();
                    $expired = !$connected && $page->token_expires_at?->isPast();
                    $expiresSoon = $connected && $page->token_expires_at?->lte(now()->addDays(7));
                @endphp
                <tr>
                    <td class="sm-destination-number">{{ $pages->firstItem()+$loop->index }}</td>
                    <th scope="row">
                        <div class="sm-destination-identity">
                            <span class="sm-provider" data-provider="{{ $page->provider }}" aria-hidden="true">{{ $page->provider === 'facebook' ? 'f' : 'in' }}</span>
                            <div><strong>{{ $page->name }}</strong><small>{{ $page->destinationLabel() }}</small>@if($page->provider!=='linkedin-member')<small>{{ $page->page_id }}</small>@endif</div>
                        </div>
                    </th>
                    <td>
                        <span class="sm-destination-status" data-state="{{ $connected ? 'connected' : ($expired ? 'expired' : 'disconnected') }}">{{ $connected ? 'Connected' : ($expired ? 'Expired' : 'Disconnected') }}</span>
                        @if($connected)<small>Saved connection · remote access not currently checked</small>@endif
                    </td>
                    <td>
                        @if($page->verified_at)
                            <span>{{ $page->verified_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y') }}</span>
                            <small>{{ $page->verified_at->copy()->timezone(config('social-publishing.timezone'))->format('H:i') }}</small>
                        @else <small>Not verified</small> @endif
                    </td>
                    <td>
                        @if($page->token_expires_at)
                            <span>{{ $page->token_expires_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y') }}</span>
                            <small>{{ $page->token_expires_at->copy()->timezone(config('social-publishing.timezone'))->format('H:i') }}</small>
                            @if($expiresSoon)<small class="sm-queue-warning">Expires within 7 days · reconnect soon</small>@endif
                        @elseif($connected)
                            <small>Token expiry unknown · provider verification required at delivery</small>
                        @else <small>—</small> @endif
                    </td>
                    <td>
                        <div class="sm-destination-actions">
                            @if(\App\Support\SocialPageOAuth::available($page->provider))
                                <form method="post" action="{{ route('admin.social-media.oauth.start',$page->provider) }}">@csrf
                                    <button type="submit" class="sm-button" aria-label="Reconnect {{ $page->name }} with {{ $page->provider==='facebook' ? 'Facebook' : 'LinkedIn' }}">Reconnect</button>
                                </form>
                            @elseif($page->provider!=='linkedin-member')
                                <a class="sm-button" href="{{ route('admin.social-media.connect',['provider'=>$page->provider,'page_id'=>$page->page_id]) }}" aria-label="Reconnect {{ $page->name }}">Reconnect</a>
                            @else
                                <small>Configure LinkedIn personal profile OAuth to reconnect.</small>
                            @endif
                            @if($connected)
                                <form action="{{ route('admin.social-media.pages.disconnect',$page) }}" method="post">@csrf @method('DELETE')
                                    <button type="submit" class="sm-button sm-destination-disconnect" aria-label="Disconnect {{ $page->name }} ({{ $page->destinationLabel() }})">Disconnect</button>
                                </form>
                            @endif
                        </div>
                        @if(!\App\Support\SocialPageOAuth::available($page->provider) && $page->provider!=='linkedin-member')
                            <small>{{ $page->provider==='facebook' ? 'Discover Pages with a fresh User Access Token.' : 'Native authorization is not configured.' }}</small>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="sm-destination-empty">No Pages connected. Connect a Page or your LinkedIn personal profile. <a class="sm-link" href="{{ route('admin.social-media.connect') }}">Connect destination</a></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="sm-destination-footer">
        <small>Showing {{ $pages->firstItem() ?? 0 }}–{{ $pages->lastItem() ?? 0 }} of {{ $pages->total() }} destinations</small>
        <nav class="sm-destination-pagination" aria-label="Destination pagination">
            @if($pages->onFirstPage())
                <span class="sm-button" aria-disabled="true">Previous</span>
            @else
                <a class="sm-button" href="{{ $pages->previousPageUrl() }}" rel="prev">Previous</a>
            @endif
            @php
                $numbers = array_unique(array_merge([1], range(max(1,$pages->currentPage()-1),min($pages->lastPage(),$pages->currentPage()+1)), [$pages->lastPage()]));
                sort($numbers);
                $previousNumber = 0;
            @endphp
            @foreach($numbers as $number)
                @if($previousNumber && $number>$previousNumber+1)<span class="sm-destination-ellipsis" aria-hidden="true">…</span>@endif
                @if($number===$pages->currentPage())
                    <span class="sm-button sm-destination-current" aria-current="page" aria-label="Page {{ $number }}">{{ $number }}</span>
                @else
                    <a class="sm-button" href="{{ $pages->url($number) }}" aria-label="Page {{ $number }}">{{ $number }}</a>
                @endif
                @php $previousNumber = $number; @endphp
            @endforeach
            @if($pages->hasMorePages())
                <a class="sm-button" href="{{ $pages->nextPageUrl() }}" rel="next">Next</a>
            @else
                <span class="sm-button" aria-disabled="true">Next</span>
            @endif
        </nav>
        <form class="sm-destination-jump" method="get" action="{{ route('admin.social-media.destinations') }}">
            @if(is_string(request()->query('lang')))<input type="hidden" name="lang" value="{{ request()->query('lang') }}">@endif
            <input type="hidden" name="per_page" value="{{ $pages->perPage() }}">
            <label for="sm-destination-jump">Go to</label>
            <input id="sm-destination-jump" name="page" type="number" min="1" max="{{ $pages->lastPage() }}" value="{{ $pages->currentPage() }}" required>
            <button type="submit" class="sm-button">Go</button>
        </form>
    </div>
</section>
