<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class MobileStudyNavigationTest extends TestCase
{
    use RefreshDatabase;

    private const PATHS = ['/courses', '/assessments/exams', '/assessments/quizzes', '/dictionary', '/library'];

    private function navigation(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($dom);
    }

    public function test_five_localized_public_links_are_server_rendered_in_order(): void
    {
        foreach ([
            'en' => ['Courses', 'Exams', 'Quizzes', 'Dictionary', 'Library'],
            'km' => ['វគ្គសិក្សា', 'ការប្រឡង', 'កម្រងសំណួរ', 'វចនានុក្រម', 'បណ្ណាល័យ'],
            'zh' => ['课程', '考试', '测验', '词典', '图书馆'],
        ] as $locale => $labels) {
            $xpath = $this->navigation($this->get('/courses?lang='.$locale)->assertOk()->getContent());
            $dock = $xpath->query('//nav[@data-mobile-study-navigation]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $dock);
            $links = $xpath->query('.//a[@data-mobile-study-link]', $dock);
            $this->assertCount(5, $links);
            $this->assertSame('0', $dock->getAttribute('data-active-index'));
            foreach ($links as $i => $link) {
                $this->assertSame(self::PATHS[$i], parse_url($link->getAttribute('href'), PHP_URL_PATH));
                parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY) ?? '', $params);
                $this->assertSame($locale, $params['lang'] ?? null);
                $this->assertSame($labels[$i], trim($link->textContent));
                $this->assertSame((string) $i, $link->getAttribute('data-mobile-study-link'));
                $this->assertSame($i === 0 ? 'page' : '', $link->getAttribute('aria-current'));
                $this->assertSame(1, $xpath->query('.//svg[@aria-hidden="true" and @focusable="false"]', $link)->length);
            }
        }
    }

    public function test_existing_catalog_endpoints_have_one_authoritative_current_destination(): void
    {
        foreach ([0, 1, 2, 4] as $index) {
            $html = $this->get(self::PATHS[$index].'?lang=en')->assertOk()->getContent();
            $xpath = $this->navigation($html);
            $dock = $xpath->query('//nav[@data-mobile-study-navigation]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $dock);
            $this->assertSame((string) $index, $dock->getAttribute('data-active-index'));
            $current = $xpath->query('.//a[@aria-current]', $dock);
            $this->assertCount(1, $current);
            $this->assertSame((string) $index, $current->item(0)->getAttribute('data-mobile-study-link'));
            $this->assertSame('page', $current->item(0)->getAttribute('aria-current'));
        }

        $xpath = $this->navigation($this->get('/?lang=en')->assertOk()->getContent());
        $dock = $xpath->query('//nav[@data-mobile-study-navigation]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $dock);
        $this->assertFalse($dock->hasAttribute('data-active-index'));
        $this->assertCount(0, $xpath->query('.//a[@aria-current]', $dock));
    }

    public function test_dictionary_component_matches_the_canonical_path_without_assuming_a_route_name(): void
    {
        // The independent dictionary implementation is not part of this release branch.
        // Exercise the component against the deployed URL shape, not a fictitious controller.
        foreach (['/dictionary' => 'page', '/dictionary/example' => 'true'] as $path => $state) {
            $this->app->instance('request', Request::create($path.'?lang=en'));
            $xpath = $this->navigation(view('partials.mobile-study-navigation')->render());
            $dock = $xpath->query('//nav[@data-mobile-study-navigation]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $dock);
            $this->assertSame('3', $dock->getAttribute('data-active-index'));
            $current = $xpath->query('.//a[@aria-current]', $dock);
            $this->assertCount(1, $current);
            $this->assertSame($state, $current->item(0)->getAttribute('aria-current'));
        }
    }
}
