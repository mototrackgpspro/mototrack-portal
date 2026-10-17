<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Tobuli\Entities\Page;

/**
 * The legal pages the mobile app shows inside the app: Terms and conditions, Privacy policy.
 * The text is the portal's own page (Admin > Pages, slugs `terms_conditions` and `privacy_policy`). If that page is
 * missing or empty, a fixed text from resources/views/legal is used. Public: no login needed.
 *
 *   GET /api/legal-pages          the list, each with the `url` the app opens in a web view
 *   GET /api/legal-pages/{slug}   one page as JSON { slug, title, content (HTML), url }
 */
class LegalPagesController extends Controller
{
    /** slug => fallback title (also the name of the fixed-text view in resources/views/legal) */
    const PAGES = [
        'terms_conditions' => 'Terms and Conditions',
        'privacy_policy'   => 'Privacy Policy',
    ];

    /** @return array [title, html] of a page: the Admin > Pages row, else the fixed text */
    public static function resolve($slug)
    {
        $page = Page::where('slug', $slug)->first();

        $content = $page ? trim((string) $page->content) : '';

        return [
            $page && $page->title ? $page->title : self::PAGES[$slug],
            $content !== '' ? $content : view('legal.' . $slug)->render(),
        ];
    }

    public function index()
    {
        $items = [];
        foreach (self::PAGES as $slug => $fallbackTitle) {
            list($title) = self::resolve($slug);

            $items[] = [
                'slug'  => $slug,
                'title' => $title,
                'url'   => url('legal/' . $slug),
            ];
        }

        return response()->json(['status' => 1, 'items' => $items], 200);
    }

    public function show($slug)
    {
        if (!isset(self::PAGES[$slug])) {
            return response()->json(['status' => 0, 'message' => 'Page not found'], 404);
        }

        list($title, $content) = self::resolve($slug);

        return response()->json([
            'status' => 1,
            'item'   => [
                'slug'    => $slug,
                'title'   => $title,
                'content' => $content,
                'url'     => url('legal/' . $slug),
            ],
        ], 200);
    }
}
