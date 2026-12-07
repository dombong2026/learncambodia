<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class FooterColumns
{
    public const MAX_ROWS = 12;

    public static function defaults(): array
    {
        $info=fn ($slug)=>route('information.show',$slug,false);
        $category=fn ($q)=>route('categories.index',['q'=>$q],false);
        $link=fn ($label,$url,$label2=null,$url2=null)=>compact('label','url','label2','url2');

        return [
            ['title'=>'','description'=>PlatformBranding::text('tagline') ?? '', 'links'=>[
                $link('About Us (អំពីយើង)',$info('about')),
                $link('Our Instructors',$info('instructors')),
                $link(__('frontend.articles'),route('articles.index',[],false)),
                $link('Careers / Teach With Us',$info('careers')),
                $link('Partners & Schools',$info('partners')),
            ]],
            ['title'=>'English Courses','description'=>'','links'=>[
                $link('Beginner (A1–A2)',route('cefr.index',[],false).'#A1'),
                $link('Intermediate (B1–B2)',route('cefr.index',[],false).'#B1'),
                $link('Advanced (C1–C2)',route('cefr.index',[],false).'#C1'),
                $link('Business English',$category('Business English')),
                $link('Academic English (EAP)',$category('EAP')),
            ]],
            ['title'=>'Exams & Teaching','description'=>'','links'=>[
                $link('IELTS Preparation',$category('IELTS')),
                $link('TOEFL',$category('TOEFL'),'TOEIC',$category('TOEIC')),
                $link('PTE',$category('PTE'),'Duolingo (DET)',$category('DET')),
                $link('TEFL',$category('TEFL'),'TESOL',$category('TESOL')),
                $link('CELTA',$category('CELTA'),'TKT',$category('TKT')),
            ]],
            ['title'=>'Student Support','description'=>'','links'=>[
                $link('Placement Test Information',$info('placement')),
                $link('Exam Score Guide',$info('scores')),
                $link('FAQs',$info('faq')),
                $link('Contact Us',$info('contact')),
                $link(__('certificate_verification.title'),route('certificates.verify',[],false)),
                $link('Policy Center',route('policies.index',[],false)),
                $link('Privacy',$info('privacy'),'Terms',$info('terms')),
            ]],
        ];
    }

    public static function approved(): ?array
    {
        $columns=Appearance::approved('footer')['footer_columns'] ?? null;
        if (!is_array($columns)) return null;
        try { return self::validate($columns); }
        catch (ValidationException) { return null; }
    }

    private static function safeUrl(string $url): bool
    {
        if ($url==='' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
        if (str_starts_with($url,'/')) return !str_starts_with($url,'//');
        $parsed=parse_url($url);
        return is_array($parsed) && in_array(strtolower($parsed['scheme']??''),['https','http'],true)
            && !empty($parsed['host']) && !isset($parsed['user']) && !isset($parsed['pass'])
            && filter_var($url,FILTER_VALIDATE_URL)!==false;
    }

    public static function validate(mixed $columns): array
    {
        $data=Validator::make(['footer_columns'=>$columns],[
            'footer_columns'=>['required','array','list','size:4'],
            'footer_columns.*'=>['required','array:title,description,links'],
            'footer_columns.*.title'=>['nullable','string','max:100'],
            'footer_columns.*.description'=>['nullable','string','max:300'],
            'footer_columns.*.links'=>['sometimes','array','list','max:'.self::MAX_ROWS],
            'footer_columns.*.links.*'=>['required','array:label,url,label2,url2'],
            'footer_columns.*.links.*.label'=>['nullable','string','max:100'],
            'footer_columns.*.links.*.url'=>['nullable','string','max:2048'],
            'footer_columns.*.links.*.label2'=>['nullable','string','max:100'],
            'footer_columns.*.links.*.url2'=>['nullable','string','max:2048'],
        ])->validate()['footer_columns'];
        $result=[];
        foreach ($data as $index=>$column) {
            $title=trim($column['title']??'');
            if ($index>0 && $title==='') throw ValidationException::withMessages(["footer_columns.$index.title"=>'Enter a column heading.']);
            $links=[];
            foreach ($column['links']??[] as $row=>$entry) {
                $label=trim($entry['label']??''); $url=trim($entry['url']??'');
                $label2=trim($entry['label2']??''); $url2=trim($entry['url2']??'');
                if ($label==='' && $url==='' && $label2==='' && $url2==='') continue;
                if ($label==='' || !self::safeUrl($url)) throw ValidationException::withMessages(["footer_columns.$index.links.$row.url"=>'Enter a link label and a valid internal path or HTTP(S) URL.']);
                if (($label2!=='' || $url2!=='') && ($label2==='' || !self::safeUrl($url2))) throw ValidationException::withMessages(["footer_columns.$index.links.$row.url2"=>'Enter both the second label and a valid URL, or leave both blank.']);
                $links[]=compact('label','url','label2','url2');
            }
            $result[]=['title'=>$title,'description'=>trim($column['description']??''),'links'=>$links];
        }
        return $result;
    }
}
