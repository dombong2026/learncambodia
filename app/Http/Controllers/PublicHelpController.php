<?php
namespace App\Http\Controllers;

use App\Models\ContentEntry;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PublicHelpController extends Controller
{
    public function index(Request $request): View
    {
        $data=$request->validate(['q'=>['nullable','string','max:80']]);
        $query=trim((string)($data['q']??''));
        $content=fn($type)=>ContentEntry::where('type',$type)->where('status','published')
            ->when($query!=='',fn($q)=>$q->where(function($inner)use($query){
                $inner->where('title','like','%'.$query.'%')
                    ->orWhere('summary','like','%'.$query.'%');
            }))->orderBy('title');
        $faqs=$content('faq')->limit(20)->get();
        $topicOf = static fn (string $title): string => match (true) {
            preg_match('/membership|premium/i', $title) === 1 => 'membership',
            preg_match('/invoice|payment|discount|billing/i', $title) === 1 => 'billing',
            preg_match('/quiz|exam|assessment|score|placement test/i', $title) === 1 => 'practice',
            preg_match('/course|lesson|enroll|subject|CEFR/i', $title) === 1 => 'courses',
            preg_match('/account|troubleshoot|sound|error|support/i', $title) === 1 => 'support',
            default => 'tools',
        };
        $topic = $request->query('topic');
        $topic = in_array($topic, ['membership','billing','practice','courses','support','tools'], true) ? $topic : '';
        $sort = $request->query('sort');
        $sort = in_array($sort, ['newest','za'], true) ? $sort : 'az';
        $guides = $content('help_article');
        if ($topic !== '') {
            $ids = (clone $guides)->pluck('title', 'id')->filter(fn ($title) => $topicOf($title) === $topic)->keys();
            $guides->whereIn('id', $ids);
        }
        if ($sort === 'newest') {
            $guides->reorder('published_at', 'desc')->orderByDesc('id');
        } else {
            $guides->reorder('title', $sort === 'za' ? 'desc' : 'asc')->orderBy('id');
        }
        $articles = $guides->paginate(10)->withQueryString();

        return view('support.public-help',compact('faqs','articles','query','topic','sort','topicOf'));
    }

    public function show(string $kind, string $entry): View
    {
        abort_unless(in_array($kind,['faqs','articles'],true),404);
        $type=$kind==='faqs'?'faq':'help_article';
        $content=ContentEntry::where('type',$type)->where('status','published')
            ->where('slug',$entry)->firstOrFail();
        return view('support.public-help-show',compact('content'));
    }
}
