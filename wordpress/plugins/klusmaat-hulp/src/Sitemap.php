<?php
declare(strict_types=1);

namespace Klusmaat\Hulp;

final class Sitemap extends \WP_Sitemaps_Provider
{
    public function __construct()
    {
        $this->name = 'hulp';
        $this->object_type = 'hulp';
    }

    public function get_url_list($page_num, $object_subtype = ''): array
    {
        $urls = [['loc' => Pagina::url()]];
        foreach (array_keys(Vragen::LIJST) as $slug) {
            $urls[] = ['loc' => Pagina::url($slug)];
        }
        return $urls;
    }

    public function get_max_num_pages($object_subtype = ''): int
    {
        return 1;
    }
}
