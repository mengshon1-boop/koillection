<?php

declare(strict_types=1);

namespace App\Service\Scraper;

use App\Enum\DatumTypeEnum;
use App\Enum\ScraperTypeEnum;
use App\Model\ScrapingItem;

class HtmlItemScraper extends HtmlScraper
{
    private const VALID_IMAGE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'ico'
    ];

    public function scrap(ScrapingItem $scraping): array
    {
        $crawler = $this->getCrawler($scraping);
        $scraper = $scraping->getScraper();

        $image = $scraping->getScrapImage() ? $this->extract($scraper->getImagePath(), DatumTypeEnum::TYPE_TEXT, $crawler, $scraping) : null;
        $image = $this->guessHost($image, $scraping);

        if ($image !== null) {
            $this->validateImageUrl($image);
        }

        return [
            'name' => $scraping->getScrapName() ? $this->extract($scraper->getNamePath(), DatumTypeEnum::TYPE_TEXT, $crawler, $scraping) : null,
            'image' => $image,
            'data' => $this->scrapData($scraping, $crawler, ScraperTypeEnum::TYPE_ITEM),
            'scrapedUrl' => $scraping->getUrl()
        ];
    }

    private function validateImageUrl(string $imageUrl): void
    {
        if (str_starts_with($imageUrl, 'data:')) {
            throw new \RuntimeException('Data URLs are not allowed for images');
        }

        $urlParts = parse_url($imageUrl);
        if ($urlParts === false || !isset($urlParts['path'])) {
            return;
        }

        $path = $urlParts['path'];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension !== '' && !in_array($extension, self::VALID_IMAGE_EXTENSIONS, true)) {
            throw new \RuntimeException(
                sprintf(
                    'Invalid image URL: "%s" is not a valid image extension. Supported extensions: %s',
                    $extension,
                    implode(', ', self::VALID_IMAGE_EXTENSIONS)
                )
            );
        }
    }
}
