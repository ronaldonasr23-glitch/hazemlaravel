<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Http\Controllers\AppointmentController;
use Illuminate\Http\Request;

class PageController extends Controller
{
    /**
     * Resolve a captured page by its FULL relative path (hierarchical,
     * per-language). '' is the home page. Arabic paths arrive percent-encoded
     * and are decoded before lookup so they match the stored UTF-8 path.
     */
    public function show(Request $request, string $path = '')
    {
        $path = trim(rawurldecode($path), '/');

        // The online-appointment page is now a dynamic booking UI (served at its
        // exact original URL via the catch-all, so the trailing-slash URL in
        // Search Console still resolves 200).
        if ($path === 'online-appointment') {
            return app(AppointmentController::class)->index();
        }

        // Old WordPress /page/N pagination (frozen on the captured blog pages,
        // so its links 404) → the dynamic archive with a working ?page query.
        if (preg_match('#^(ar/)?(blogs?|المدونة-الطبية|المدونة)/page/(\d+)$#u', $path, $m)) {
            $isAr = $m[1] === 'ar/' || in_array($m[2], ['المدونة-الطبية', 'المدونة'], true);
            $n = max(1, (int) $m[3]);

            return redirect(($isAr ? '/ar/blogs' : '/blogs') . ($n > 1 ? '?page=' . $n : ''), 301);
        }

        // Old captured Arabic blog-index slugs → the canonical dynamic Arabic blog.
        if (in_array($path, ['المدونة-الطبية', 'ar/المدونة-الطبية', 'المدونة', 'ar/المدونة'], true)) {
            return redirect('/ar/blogs', 301);
        }

        // The living-blog archive must always render dynamically from the posts
        // table — even at the trailing-slash URL /blogs/ (the canonical one),
        // which otherwise falls through to the frozen captured blog page and
        // never shows newly published / scheduled articles.
        if (in_array($path, ['blogs', 'blog'], true)) {
            return app(BlogController::class)->index($request, 'en');
        }
        if (in_array($path, ['ar/blogs', 'ar/blog'], true)) {
            return app(BlogController::class)->index($request, 'ar');
        }

        $page = Page::where('path', $path)->where('is_published', true)->first();
        if ($page !== null) {
            return response()->view('captured', [
                'htmlLang'    => $page->html_lang ?: 'en-US',
                'htmlDir'     => $page->html_dir,
                'bodyClass'   => $page->body_class,
                'head'        => $page->head_html,
                'contentHtml' => $page->content_html,
            ]);
        }

        // Articles are no longer captured as static pages — they render
        // dynamically from the posts table at their exact original permalink.
        // Scheduled (future) posts stay 404 until their date, exactly like WP.
        $post = Post::published()->where('path', $path)->first();
        if ($post !== null) {
            return app(BlogController::class)->renderSingle($post);
        }

        // Nothing real matched. Before 404ing, recover the old WordPress URL
        // shapes Google still crawls (RSS feeds, /en prefix, FAQ permalinks,
        // author/post archives) with a 301 to the RELEVANT live page — never a
        // blanket redirect to the home page (Google treats that as a soft 404).
        // Every target here is a page that returns 200 (verified on the live
        // site); genuinely-unknown paths (spam, wp-admin, …) still 404.
        if (($recovery = $this->recoveryRedirect($path)) !== null) {
            return $recovery;
        }

        abort(404);
    }

    /**
     * Map a dead old-WordPress path to the relevant current page, or return
     * null to let it 404. Only runs after the Page and Post lookups miss, so a
     * real page never reaches here and can't be hijacked by a pattern.
     */
    private function recoveryRedirect(string $path): ?\Illuminate\Http\RedirectResponse
    {
        // 1. Old RSS feed URLs (…/feed/) → the content they belonged to.
        if (preg_match('#^(.+)/feed$#u', $path, $m)) {
            return redirect('/' . $m[1], 301);
        }

        // 2. /en prefix — the site serves English with no language prefix.
        if ($path === 'en') {
            return redirect('/', 301);
        }
        if (preg_match('#^en/(.+)$#u', $path, $m)) {
            return redirect('/' . $m[1], 301);
        }

        // 3. Old WordPress FAQ permalinks (/medical-faq/…, /faq-topic/…) →
        //    the current FAQ page in the matching language.
        if (preg_match('#^ar/(medical-faq|faq-topic)(/|$)#u', $path)) {
            return redirect('/ar/الأسئلة-الشائعة', 301);
        }
        if (preg_match('#^(medical-faq|faq-topic)(/|$)#u', $path)) {
            return redirect('/faqs', 301);
        }

        // 4. WordPress author/category/date archives and any unmatched
        //    /archives/{id} → the blog archive (relevant, same content type).
        if (preg_match('#^(ar/)?archives(/|$)#u', $path, $m)) {
            return redirect(($m[1] ?? '') !== '' ? '/ar/blogs' : '/blogs', 301);
        }

        // 5. Old service-structure URLs whose specific page isn't individually
        //    mapped → the current services hub. (DB redirects for the pages we
        //    DID map still win: they run in middleware, before this controller.)
        if (preg_match('#^(ar/)?(clinic-services|surgical-services)(/|$)#u', $path, $m)) {
            return redirect(($m[1] ?? '') !== '' ? '/ar/الخدمات-والعمليات' : '/services', 301);
        }
        if (preg_match('#^(ar/)?(3mliat|خدمات-العيادة)(/|$)#u', $path)) {
            return redirect('/ar/الخدمات-والعمليات', 301);
        }
        if (preg_match('#^(ar/)?exercises(/|$)#u', $path, $m)) {
            return redirect(($m[1] ?? '') !== '' ? '/ar/الخدمات-والعمليات' : '/services', 301);
        }

        // 6. A couple of stray old slugs with an obvious current home.
        if ($path === 'medical-blogs') {
            return redirect('/blogs', 301);
        }
        if ($path === 'contact') {
            return redirect('/contact-us', 301);
        }

        return null;
    }
}
