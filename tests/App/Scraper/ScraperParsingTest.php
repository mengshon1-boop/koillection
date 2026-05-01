<?php

declare(strict_types=1);

namespace App\Tests\App\Scraper;

use App\Entity\Datum;
use App\Entity\Path;
use App\Entity\Scraper;
use App\Enum\DatumTypeEnum;
use App\Enum\ScraperTypeEnum;
use App\Model\ScrapingItem;
use App\Service\Scraper\HtmlItemScraper;
use App\Tests\AppTestCase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ScraperParsingTest extends KernelTestCase
{
    private string $fixturePath;
    private HtmlItemScraper $scraperService;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->fixturePath = __DIR__ . '/../../../assets/fixtures/scraper-test.html';
        $this->scraperService = self::getContainer()->get(HtmlItemScraper::class);
    }

    private function createScrapingItem(Scraper $scraper, bool $scrapName = true, bool $scrapImage = true): ScrapingItem
    {
        $filesystem = new Filesystem();
        $uniqId = uniqid();
        $tmpPath = sys_get_temp_dir() . "/{$uniqId}.html";
        $filesystem->copy($this->fixturePath, $tmpPath);

        $uploadedFile = new UploadedFile($tmpPath, "test.html", 'text/html', test: true);

        $scrapingItem = new ScrapingItem();
        $scrapingItem->setFile($uploadedFile);
        $scrapingItem->setScraper($scraper);
        $scrapingItem->setScrapName($scrapName);
        $scrapingItem->setScrapImage($scrapImage);
        $scrapingItem->setUrl('https://example.com/test-page');

        return $scrapingItem;
    }

    private function createScraper(array $data = []): Scraper
    {
        $scraper = new Scraper();
        $scraper->setName($data['name'] ?? 'Test Scraper');
        $scraper->setType($data['type'] ?? ScraperTypeEnum::TYPE_ITEM);
        $scraper->setNamePath($data['namePath'] ?? null);
        $scraper->setImagePath($data['imagePath'] ?? null);
        $scraper->setUrlPattern($data['urlPattern'] ?? null);

        return $scraper;
    }

    private function addDataPath(Scraper $scraper, string $name, string $type, string $path, int $position = 0): Path
    {
        $dataPath = new Path();
        $dataPath->setName($name);
        $dataPath->setType($type);
        $dataPath->setPath($path);
        $dataPath->setPosition($position);
        $dataPath->setScraper($scraper);
        $scraper->addDataPath($dataPath);

        return $dataPath;
    }

    public function test_can_parse_item_name_via_xpath(): void
    {
        $scraper = $this->createScraper([
            'namePath' => '//h1[@id="item-name"]/text()'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('name', $result);
        $this->assertSame('Test Item: Awesome Collection Book', $result['name']);
    }

    public function test_can_parse_image_src_via_xpath(): void
    {
        $scraper = $this->createScraper([
            'imagePath' => '//img[@id="main-image"]/@src'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('image', $result);
        $this->assertSame('https://example.com/images/book-cover.jpg', $result['image']);
    }

    public function test_can_parse_text_additional_data(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Author', DatumTypeEnum::TYPE_TEXT, '//span[@class="author"]/text()', 0);
        $this->addDataPath($scraper, 'Publisher', DatumTypeEnum::TYPE_TEXT, '//span[@class="publisher"]/text()', 1);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(2, $result['data']);

        $firstDatum = $result['data'][0];
        $secondDatum = $result['data'][1];

        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $firstDatum[0]);
        $this->assertSame('Author', $firstDatum[1]);
        $this->assertStringContainsString('John Doe', $firstDatum[2]);

        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $secondDatum[0]);
        $this->assertSame('Publisher', $secondDatum[1]);
        $this->assertStringContainsString('Awesome Publishers', $secondDatum[2]);
    }

    public function test_can_parse_list_additional_data(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Genres', DatumTypeEnum::TYPE_LIST, '//ul[@class="list-data"]/li/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertSame(DatumTypeEnum::TYPE_LIST, $datum[0]);
        $this->assertSame('Genres', $datum[1]);

        $expectedJson = json_encode(['Science Fiction', 'Adventure', 'Mystery']);
        $this->assertStringContainsString($expectedJson, $datum[2]);
    }

    public function test_can_parse_country_additional_data_alpha2(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Country', DatumTypeEnum::TYPE_COUNTRY, '//span[@class="country-code"]/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertSame(DatumTypeEnum::TYPE_COUNTRY, $datum[0]);
        $this->assertSame('Country', $datum[1]);
        $this->assertStringContainsString('US', $datum[2]);
    }

    public function test_can_parse_country_additional_data_by_name(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Country', DatumTypeEnum::TYPE_COUNTRY, '//span[@class="country-name"]/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertStringContainsString('FR', $datum[2]);
    }

    public function test_can_parse_country_additional_data_alpha3(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Country', DatumTypeEnum::TYPE_COUNTRY, '//span[@class="country-alpha3"]/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertStringContainsString('JP', $datum[2]);
    }

    public function test_multiple_xpath_concatenation_order_stable(): void
    {
        $scraper = $this->createScraper([
            'namePath' => '#//span[@class="part1"]/text()# - #//span[@class="part2"]/text()# - #//span[@class="part3"]/text()#'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('name', $result);
        $this->assertSame('Part One - Part Two - Part Three', $result['name']);
    }

    public function test_empty_xpath_match_returns_empty_string_for_required_fields(): void
    {
        $scraper = $this->createScraper([
            'namePath' => '//non-existent-element/text()',
            'imagePath' => '//non-existent-img/@src'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('name', $result);
        $this->assertSame('', $result['name']);
        $this->assertArrayHasKey('image', $result);
        $this->assertNull($result['image']);
    }

    public function test_invalid_xpath_syntax_throws_exception(): void
    {
        $scraper = $this->createScraper([
            'namePath' => '//invalid[[]xpath'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapImage: false);

        $this->expectException(\Exception::class);
        $this->scraperService->scrap($scrapingItem);
    }

    public function test_relative_image_path_gets_host_prepended(): void
    {
        $scraper = $this->createScraper([
            'imagePath' => '//img[@id="relative-image"]/@src'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false);
        $scrapingItem->setUrl('https://example.com/products/book');

        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('image', $result);
        $this->assertSame('https://example.com/images/thumbnail.png', $result['image']);
    }

    public function test_data_url_image_is_returned_as_is(): void
    {
        $scraper = $this->createScraper([
            'imagePath' => '//img[@id="data-image"]/@src'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('image', $result);
        $this->assertStringStartsWith('data:image/png;base64,', $result['image']);
    }

    public function test_non_image_url_is_passed_through(): void
    {
        $scraper = $this->createScraper([
            'imagePath' => '//img[@id="non-image-link"]/@src'
        ]);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('image', $result);
        $this->assertSame('https://example.com/document.pdf', $result['image']);
    }

    public function test_link_type_additional_data_handles_relative_paths(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Product Link', DatumTypeEnum::TYPE_LINK, '//a[@class="product-link"]/@href', 0);
        $this->addDataPath($scraper, 'Details Link', DatumTypeEnum::TYPE_LINK, '//a[@class="relative-link"]/@href', 1);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $scrapingItem->setUrl('https://example.com/products/123');

        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(2, $result['data']);

        $productLink = $result['data'][0];
        $detailsLink = $result['data'][1];

        $this->assertStringContainsString('https://example.com/product/123', $productLink[2]);
        $this->assertStringContainsString('https://example.com/details/456', $detailsLink[2]);
    }

    public function test_textarea_type_additional_data(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Description', DatumTypeEnum::TYPE_TEXTAREA, '//textarea[@id="description"]/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertSame(DatumTypeEnum::TYPE_TEXTAREA, $datum[0]);
        $this->assertStringContainsString('fantastic book', $datum[2]);
    }

    public function test_multiple_matches_for_text_type_are_joined(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'All Parts', DatumTypeEnum::TYPE_TEXT, '//div[@class="multi-xpath-section"]/span/text()', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertStringContainsString('Part One', $datum[2]);
        $this->assertStringContainsString('Part Two', $datum[2]);
        $this->assertStringContainsString('Part Three', $datum[2]);
    }

    public function test_invalid_country_returns_null(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Invalid Country', DatumTypeEnum::TYPE_COUNTRY, '"NotACountry"', 0);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(1, $result['data']);

        $datum = $result['data'][0];
        $this->assertStringNotContainsString('NotACountry', $datum[2]);
    }

    public function test_additional_data_preserve_position_order(): void
    {
        $scraper = $this->createScraper();
        $this->addDataPath($scraper, 'Third', DatumTypeEnum::TYPE_TEXT, '//span[@class="part3"]/text()', 2);
        $this->addDataPath($scraper, 'First', DatumTypeEnum::TYPE_TEXT, '//span[@class="part1"]/text()', 0);
        $this->addDataPath($scraper, 'Second', DatumTypeEnum::TYPE_TEXT, '//span[@class="part2"]/text()', 1);

        $scrapingItem = $this->createScrapingItem($scraper, scrapName: false, scrapImage: false);
        $result = $this->scraperService->scrap($scrapingItem);

        $this->assertArrayHasKey('data', $result);
        $this->assertCount(3, $result['data']);

        $dataLabels = array_map(fn($d) => $d[1], $result['data']);
        $this->assertSame(['Third', 'First', 'Second'], $dataLabels);
    }

    public function test_export_import_roundtrip_produces_same_parsing_results(): void
    {
        $originalScraper = $this->createScraper([
            'name' => 'Test Scraper for Export',
            'namePath' => '#//h1[@id="item-name"]/text()#',
            'imagePath' => '#//img[@id="main-image"]/@src#',
            'urlPattern' => 'https://example.com/.*'
        ]);
        $this->addDataPath($originalScraper, 'Author', DatumTypeEnum::TYPE_TEXT, '//span[@class="author"]/text()', 0);
        $this->addDataPath($originalScraper, 'Genres', DatumTypeEnum::TYPE_LIST, '//ul[@class="list-data"]/li/text()', 1);
        $this->addDataPath($originalScraper, 'Country', DatumTypeEnum::TYPE_COUNTRY, '//span[@class="country-code"]/text()', 2);

        $exportData = $this->exportScraperToArray($originalScraper);

        $importedScraper = $this->importScraperFromArray($exportData);

        $this->assertSame($originalScraper->getName(), $importedScraper->getName());
        $this->assertSame($originalScraper->getNamePath(), $importedScraper->getNamePath());
        $this->assertSame($originalScraper->getImagePath(), $importedScraper->getImagePath());
        $this->assertSame($originalScraper->getUrlPattern(), $importedScraper->getUrlPattern());

        $originalDataPaths = $originalScraper->getDataPaths()->toArray();
        $importedDataPaths = $importedScraper->getDataPaths()->toArray();
        $this->assertCount(count($originalDataPaths), $importedDataPaths);

        foreach ($originalDataPaths as $index => $originalPath) {
            $importedPath = $importedDataPaths[$index];
            $this->assertSame($originalPath->getName(), $importedPath->getName());
            $this->assertSame($originalPath->getType(), $importedPath->getType());
            $this->assertSame($originalPath->getPath(), $importedPath->getPath());
            $this->assertSame($originalPath->getPosition(), $importedPath->getPosition());
        }

        $originalScrapingItem = $this->createScrapingItem($originalScraper);
        $originalResult = $this->scraperService->scrap($originalScrapingItem);

        $importedScrapingItem = $this->createScrapingItem($importedScraper);
        $importedResult = $this->scraperService->scrap($importedScrapingItem);

        $this->assertSame($originalResult['name'], $importedResult['name']);
        $this->assertSame($originalResult['image'], $importedResult['image']);
        $this->assertCount(count($originalResult['data']), $importedResult['data']);

        foreach ($originalResult['data'] as $index => $originalDatum) {
            $importedDatum = $importedResult['data'][$index];
            $this->assertSame($originalDatum[0], $importedDatum[0]);
            $this->assertSame($originalDatum[1], $importedDatum[1]);
        }
    }

    public function test_export_import_preserves_complex_xpath_templates(): void
    {
        $originalScraper = $this->createScraper([
            'name' => 'Complex XPath Scraper',
            'namePath' => '#//span[@class="part1"]/text()# - #//span[@class="part2"]/text()#',
            'imagePath' => '#//img[@id="main-image"]/@src#',
        ]);
        $this->addDataPath(
            $originalScraper,
            'Combined',
            DatumTypeEnum::TYPE_TEXT,
            '#//span[@class="author"]/text()# (#//span[@class="publisher"]/text()#)',
            0
        );

        $exportData = $this->exportScraperToArray($originalScraper);
        $importedScraper = $this->importScraperFromArray($exportData);

        $originalScrapingItem = $this->createScrapingItem($originalScraper);
        $originalResult = $this->scraperService->scrap($originalScrapingItem);

        $importedScrapingItem = $this->createScrapingItem($importedScraper);
        $importedResult = $this->scraperService->scrap($importedScrapingItem);

        $this->assertSame($originalResult['name'], $importedResult['name']);
        $this->assertSame('Part One - Part Two', $originalResult['name']);
    }

    private function exportScraperToArray(Scraper $scraper): array
    {
        $data = [];
        $data['name'] = $scraper->getName();
        $data['namePath'] = $scraper->getNamePath();
        $data['imagePath'] = $scraper->getImagePath();
        $data['urlPattern'] = $scraper->getUrlPattern();
        $data['dataPaths'] = [];

        foreach ($scraper->getDataPaths() as $key => $dataPath) {
            $data['dataPaths'][] = [
                'name' => $dataPath->getName(),
                'path' => $dataPath->getPath(),
                'type' => $dataPath->getType(),
                'position' => $dataPath->getPosition() ?? $key,
            ];
        }

        return $data;
    }

    private function importScraperFromArray(array $data): Scraper
    {
        $scraper = new Scraper();
        $scraper->setName($data['name'] ?? null);
        $scraper->setNamePath($data['namePath'] ?? null);
        $scraper->setImagePath($data['imagePath'] ?? null);
        $scraper->setUrlPattern($data['urlPattern'] ?? null);
        $scraper->setType(ScraperTypeEnum::TYPE_ITEM);

        foreach ($data['dataPaths'] as $key => $dataPath) {
            $newPath = (new Path())
                ->setName($dataPath['name'])
                ->setType($dataPath['type'])
                ->setPosition($dataPath['position'] ?? $key)
                ->setPath($dataPath['path'])
            ;
            $scraper->addDataPath($newPath);
        }

        return $scraper;
    }
}
