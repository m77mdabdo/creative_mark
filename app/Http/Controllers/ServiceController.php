<?php

namespace App\Http\Controllers;

use App\Content\ContentCache;
use App\Content\PageData;
use App\Content\ServicePageBuilder;
use App\Models\Service;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A business solution's detail page (FR-031..033). It is an editable CMS page (key "service-{slug}") created from
 * the service record the first time it is needed; the original fixed layout remains as a fallback.
 */
class ServiceController
{
    public function __invoke(PageData $data, string $slug): Response
    {
        $locale = app()->getLocale();
        [$component, $props] = ContentCache::remember("service-view.{$locale}.{$slug}", function () use ($data, $slug, $locale) {
            $service = Service::query()->where('slug', $slug)->live()->with('translations')->firstOrFail();
            $page = ServicePageBuilder::ensure($service);

            return $page->published_revision_id
                ? ['ContentPage', $data->forPage($page->key, $locale)]
                : ['ServicePage', $data->forService($slug, $locale)];
        });

        return Inertia::render($component, $props);
    }
}
