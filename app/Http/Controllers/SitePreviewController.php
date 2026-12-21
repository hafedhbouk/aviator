<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Site\PublicOffer;
use App\Domain\Site\PublicSite;
use App\Domain\Site\SiteContent;
use App\Domain\Site\SiteImages;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Models\SiteTestimonial;
use App\Support\Files\PrivateFiles;
use App\Support\Files\PublicFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Aperçu du site public avant publication (D127) : brouillon enregistré d'une page, offre et
 * leurs images, pour le super admin connecté. Le public ne voit jamais un brouillon.
 */
class SitePreviewController extends Controller
{
    public function page(SitePage $page): View
    {
        Gate::authorize('view', $page);

        return view('site.preview-page', ['page' => $page, 'content' => SiteContent::fromArray($page->draft)]);
    }

    public function offer(SiteOffer $offer): View
    {
        Gate::authorize('view', $offer);

        return view('site.preview-offer', ['offer' => PublicOffer::from($offer)]);
    }

    /** Avis clients, publiés ou non (D138) : les avis non publiés portent la mention « non publié ». */
    public function testimonials(PublicSite $site): View
    {
        Gate::authorize('viewAny', SiteTestimonial::class);

        return view('site.preview-testimonials', ['testimonials' => $site->previewTestimonials()]);
    }

    public function image(string $path, SiteImages $images): BinaryFileResponse
    {
        Gate::authorize('viewAny', SitePage::class);
        abort_unless(PublicFiles::isStoredImage($path, PublicFiles::SITE_DIRECTORY) && $images->isUsed($path), 404);

        return PrivateFiles::response($path, 'image-du-site');
    }
}
