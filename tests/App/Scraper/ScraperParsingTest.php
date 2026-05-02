<?php

declare(strict_types=1);

namespace App\Tests\App\Scraper;

use App\Enum\DatumTypeEnum;
use App\Enum\ScraperTypeEnum;
use App\Tests\AppTestCase;
use App\Tests\Factory\PathFactory;
use App\Tests\Factory\ScraperFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ScraperParsingTest extends AppTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private string $fixtureHtmlPath;
    private string $fixtureDir;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->followRedirects();
        $this->fixtureDir = __DIR__ . '/../../../assets/fixtures';
        $this->fixtureHtmlPath = $this->fixtureDir . '/scraper-test.html';
    }

    private function createTestHtmlFile(array $overrides = []): UploadedFile
    {
        $filesystem = new Filesystem();
        $uniqId = uniqid();
        $tmpPath = sys_get_temp_dir() . "/scraper-test-{$uniqId}.html";

        $defaultHtml = <<<HTML
<!DOCTYPE html>
<html>
<head><title>Test</title></head>
<body>
    <h1 id="item-name">Test Item: Awesome Collection Book</h1>
    <img id="main-image" src="https://example.com/images/book-cover.jpg" alt="Book">
    <img id="relative-image" src="/images/thumbnail.png" alt="Relative">
    <img id="data-image" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==" alt="Data">
    <img id="non-image" src="https://example.com/document.pdf" alt="PDF">
    <span class="author">John Doe</span>
    <span class="publisher">Awesome Publishers</span>
    <ul class="genres">
        <li>Science Fiction</li>
        <li>Adventure</li>
        <li>Mystery</li>
    </ul>
    <span class="country-code">US</span>
    <span class="country-name">France</span>
    <span class="part1">Part One</span>
    <span class="part2">Part Two</span>
    <span class="part3">Part Three</span>
    <a class="product-link" href="https://example.com/product/123">View Product</a>
    <a class="relative-link" href="/details/456">Details</a>
</body>
</html>
HTML;

        $html = $overrides['html'] ?? $defaultHtml;
        $filesystem->dumpFile($tmpPath, $html);

        return new UploadedFile($tmpPath, "test-{$uniqId}.html", 'text/html', test: true);
    }

    public function test_can_create_scraper_with_xpath_configuration(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers/add');

        $crawler = $this->client->submitForm('Submit', [
            'scraper[name]' => 'Test Scraper',
            'scraper[namePath]' => '//h1[@id="item-name"]/text()',
            'scraper[imagePath]' => '//img[@id="main-image"]/@src',
            'scraper[dataPaths][0][name]' => 'Author',
            'scraper[dataPaths][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'scraper[dataPaths][0][path]' => '//span[@class="author"]/text()',
            'scraper[dataPaths][0][position]' => '1',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Test Scraper', $crawler->filter('h1')->text());

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);
    }

    public function test_scrap_endpoint_returns_parsed_name_from_local_html(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//h1[@id="item-name"]/text()',
            'imagePath' => '//img[@id="main-image"]/@src',
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('name', $content);
        $this->assertArrayHasKey('image', $content);
        $this->assertSame('Test Item: Awesome Collection Book', $content['name']);
        $this->assertSame('https://example.com/images/book-cover.jpg', $content['image']);
    }

    public function test_scrap_endpoint_parses_text_additional_data(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//h1[@id="item-name"]/text()',
        ]);

        $authorPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="author"]/text()',
            'position' => 1,
        ]);

        $publisherPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Publisher',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="publisher"]/text()',
            'position' => 2,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'dataToScrap' => [$authorPath->getId(), $publisherPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $content);
        $this->assertCount(2, $content['data']);
    }

    public function test_scrap_endpoint_parses_list_additional_data(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
        ]);

        $genresPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Genres',
            'type' => DatumTypeEnum::TYPE_LIST,
            'path' => '//ul[@class="genres"]/li/text()',
            'position' => 1,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'dataToScrap' => [$genresPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $content);
        $this->assertCount(1, $content['data']);

        $datumHtml = $content['data'][0][2];
        $this->assertStringContainsString('Science Fiction', $datumHtml);
        $this->assertStringContainsString('Adventure', $datumHtml);
        $this->assertStringContainsString('Mystery', $datumHtml);
    }

    public function test_scrap_endpoint_parses_country_additional_data(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
        ]);

        $countryPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Country',
            'type' => DatumTypeEnum::TYPE_COUNTRY,
            'path' => '//span[@class="country-code"]/text()',
            'position' => 1,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'dataToScrap' => [$countryPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $content);
        $this->assertCount(1, $content['data']);

        $datumHtml = $content['data'][0][2];
        $this->assertStringContainsString('US', $datumHtml);
    }

    public function test_scrap_endpoint_parses_country_by_name(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
        ]);

        $countryPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Country',
            'type' => DatumTypeEnum::TYPE_COUNTRY,
            'path' => '//span[@class="country-name"]/text()',
            'position' => 1,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'dataToScrap' => [$countryPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $datumHtml = $content['data'][0][2];
        $this->assertStringContainsString('FR', $datumHtml);
    }

    public function test_multiple_xpath_concatenation_order_stable(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '#//span[@class="part1"]/text()# - #//span[@class="part2"]/text()# - #//span[@class="part3"]/text()#',
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertSame('Part One - Part Two - Part Three', $content['name']);
    }

    public function test_scrap_endpoint_returns_error_for_invalid_xpath_syntax(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//invalid[[]xpath-syntax',
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(400, $response->getStatusCode());

        $errorMessage = $response->getContent();
        $this->assertNotEmpty($errorMessage);
        $this->assertStringNotContainsString('notice', strtolower($errorMessage));
        $this->assertStringNotContainsString('warning', strtolower($errorMessage));

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);
    }

    public function test_scrap_with_empty_name_path_does_not_create_records(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//non-existent-element/text()',
            'imagePath' => '//img[@id="main-image"]/@src',
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertSame('', $content['name']);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);
    }

    public function test_invalid_xpath_in_additional_data_returns_error(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//h1[@id="item-name"]/text()',
        ]);

        $invalidPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Invalid XPath',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//invalid[[]xpath',
            'position' => 1,
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'dataToScrap' => [$invalidPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(400, $response->getStatusCode());

        $errorMessage = $response->getContent();
        $this->assertNotEmpty($errorMessage);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);
    }

    public function test_scrap_endpoint_returns_empty_for_nonexistent_xpath(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//non-existent-element/text()',
            'imagePath' => '//non-existent-img/@src',
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertSame('', $content['name']);
        $this->assertNull($content['image']);
    }

    public function test_scrap_endpoint_handles_relative_image_path(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'imagePath' => '//img[@id="relative-image"]/@src',
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapImage' => '1',
                    'url' => 'https://example.com/products/book',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertSame('https://example.com/images/thumbnail.png', $content['image']);
    }

    public function test_scrap_endpoint_should_return_error_for_data_image_url(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'imagePath' => '//img[@id="data-image"]/@src',
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapImage' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();

        if ($response->getStatusCode() === 400) {
            $errorMessage = $response->getContent();
            $this->assertNotEmpty($errorMessage);
            $this->assertStringContainsStringIgnoringCase('image', $errorMessage);
        } else {
            $content = json_decode($response->getContent(), true);
            if (isset($content['image']) && str_starts_with($content['image'], 'data:image')) {
                $this->fail('data:image URL should return error, not be passed through. Current behavior: image=' . $content['image']);
            }
        }

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);
    }

    public function test_scrap_endpoint_should_return_error_for_non_image_url(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'imagePath' => '//img[@id="non-image"]/@src',
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapImage' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();

        if ($response->getStatusCode() === 400) {
            $errorMessage = $response->getContent();
            $this->assertNotEmpty($errorMessage);
            $this->assertStringContainsStringIgnoringCase('image', $errorMessage);
        } else {
            $content = json_decode($response->getContent(), true);
            if (isset($content['image']) && str_ends_with($content['image'], '.pdf')) {
                $this->fail('Non-image URL (.pdf) should return error, not be passed through. Current behavior: image=' . $content['image']);
            }
        }

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);
    }

    public function test_scrap_endpoint_handles_link_type_relative_paths(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
        ]);

        $productLinkPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Product Link',
            'type' => DatumTypeEnum::TYPE_LINK,
            'path' => '//a[@class="product-link"]/@href',
            'position' => 1,
        ]);

        $relativeLinkPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Relative Link',
            'type' => DatumTypeEnum::TYPE_LINK,
            'path' => '//a[@class="relative-link"]/@href',
            'position' => 2,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'url' => 'https://example.com/products/123',
                    'dataToScrap' => [$productLinkPath->getId(), $relativeLinkPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $content);
        $this->assertCount(2, $content['data']);
    }

    public function test_scrap_endpoint_does_not_create_database_records(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//h1[@id="item-name"]/text()',
            'imagePath' => '//img[@id="main-image"]/@src',
        ]);

        $dataPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="author"]/text()',
            'position' => 1,
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                    'dataToScrap' => [$dataPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);
    }

    public function test_failed_scrap_does_not_leave_half_records(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'namePath' => '//invalid[[]xpath',
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $response = $this->client->getResponse();
        $this->assertSame(400, $response->getStatusCode());

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(0);
    }

    public function test_edit_scraper_updates_paths_atomically(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'name' => 'Original Scraper',
        ]);

        $originalPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Original Path',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//original/text()',
            'position' => 1,
        ]);

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers/' . $scraper->getId() . '/edit');

        $crawler = $this->client->submitForm('Submit', [
            'scraper[name]' => 'Updated Scraper',
            'scraper[namePath]' => '//updated/name/text()',
            'scraper[imagePath]' => '//updated/image/@src',
            'scraper[dataPaths][0][name]' => 'Updated Path',
            'scraper[dataPaths][0][type]' => DatumTypeEnum::TYPE_LIST,
            'scraper[dataPaths][0][path]' => '//updated/list/li/text()',
            'scraper[dataPaths][0][position]' => '1',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Updated Scraper', $crawler->filter('h1')->text());

        ScraperFactory::assert()->count(1);
        PathFactory::assert()->count(1);

        $scraper->refresh();
        $this->assertSame('//updated/name/text()', $scraper->getNamePath());
        $this->assertSame('//updated/image/@src', $scraper->getImagePath());
    }

    public function test_export_import_roundtrip_produces_same_parsing_results(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'name' => 'Export Test Scraper',
            'namePath' => '//h1[@id="item-name"]/text()',
            'imagePath' => '//img[@id="main-image"]/@src',
            'urlPattern' => 'https://example.com/.*',
        ]);

        $authorPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="author"]/text()',
            'position' => 1,
        ]);

        $genresPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Genres',
            'type' => DatumTypeEnum::TYPE_LIST,
            'path' => '//ul[@class="genres"]/li/text()',
            'position' => 2,
        ]);

        $filesystem = new Filesystem();
        $uniqId = uniqid();
        $htmlContent = <<<HTML
<!DOCTYPE html>
<html>
<head><title>Test</title></head>
<body>
    <h1 id="item-name">Test Item: Awesome Collection Book</h1>
    <img id="main-image" src="https://example.com/images/book-cover.jpg" alt="Book">
    <span class="author">John Doe</span>
    <ul class="genres">
        <li>Science Fiction</li>
        <li>Adventure</li>
        <li>Mystery</li>
    </ul>
</body>
</html>
HTML;

        $htmlFilePath = sys_get_temp_dir() . "/scraper-test-{$uniqId}.html";
        $filesystem->dumpFile($htmlFilePath, $htmlContent);

        $originalHtmlFile = new UploadedFile($htmlFilePath, "test-{$uniqId}.html", 'text/html', test: true);

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                    'dataToScrap' => [$authorPath->getId(), $genresPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $originalHtmlFile,
                ]
            ]
        );

        $originalResponse = $this->client->getResponse();
        $this->assertSame(200, $originalResponse->getStatusCode());
        $originalContent = json_decode($originalResponse->getContent(), true);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers/' . $scraper->getId() . '/export');

        $exportResponse = $this->client->getResponse();
        $this->assertSame(200, $exportResponse->getStatusCode());
        $this->assertResponseHeaderSame('Content-Type', 'application/json');

        $exportData = $exportResponse->getContent();
        $this->assertJson($exportData);

        $exportUniqId = uniqid();
        $exportFilePath = sys_get_temp_dir() . "/scraper-export-{$exportUniqId}.json";
        $filesystem->dumpFile($exportFilePath, $exportData);

        $uploadedExport = new UploadedFile($exportFilePath, "scraper-{$exportUniqId}.json", 'application/json', test: true);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers');

        $crawler = $this->client->submitForm('Import', [
            'item_scraper_importer[file]' => $uploadedExport,
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Export Test Scraper', $crawler->filter('h1')->text());

        ScraperFactory::assert()->count(2);
        PathFactory::assert()->count(4);

        $importedScraper = ScraperFactory::findBy(['name' => 'Export Test Scraper']);
        $this->assertNotNull($importedScraper);

        $importedPaths = $importedScraper->getDataPaths();
        $importedAuthorPath = null;
        $importedGenresPath = null;

        foreach ($importedPaths as $path) {
            if ($path->getName() === 'Author') {
                $importedAuthorPath = $path;
            }
            if ($path->getName() === 'Genres') {
                $importedGenresPath = $path;
            }
        }

        $this->assertNotNull($importedAuthorPath);
        $this->assertNotNull($importedGenresPath);

        $newHtmlFile = new UploadedFile($htmlFilePath, "test-{$uniqId}.html", 'text/html', test: true);

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $importedScraper->getId(),
                    'scrapName' => '1',
                    'scrapImage' => '1',
                    'dataToScrap' => [$importedAuthorPath->getId(), $importedGenresPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $newHtmlFile,
                ]
            ]
        );

        $importedResponse = $this->client->getResponse();
        $this->assertSame(200, $importedResponse->getStatusCode());

        $importedContent = json_decode($importedResponse->getContent(), true);

        $this->assertSame($originalContent['name'], $importedContent['name']);
        $this->assertSame($originalContent['image'], $importedContent['image']);
        $this->assertSame($originalContent['scrapedUrl'], $importedContent['scrapedUrl']);
        $this->assertCount(count($originalContent['data']), $importedContent['data']);

        foreach ($originalContent['data'] as $index => $originalDatum) {
            $this->assertSame($originalDatum[0], $importedContent['data'][$index][0], "Type mismatch at index {$index}");
            $this->assertSame($originalDatum[1], $importedContent['data'][$index][1], "Label mismatch at index {$index}");
            $this->assertSame($originalDatum[2], $importedContent['data'][$index][2], "HTML content mismatch at index {$index}");
        }
    }

    public function test_export_import_preserves_complex_xpath_templates(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
            'name' => 'Complex XPath Scraper',
            'namePath' => '#//span[@class="part1"]/text()# - #//span[@class="part2"]/text()#',
            'imagePath' => '//img[@id="main-image"]/@src',
        ]);

        $combinedPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Combined',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '#//span[@class="author"]/text()# (#//span[@class="publisher"]/text()#)',
            'position' => 1,
        ]);

        $htmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $scraper->getId(),
                    'scrapName' => '1',
                    'dataToScrap' => [$combinedPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $htmlFile,
                ]
            ]
        );

        $originalResponse = $this->client->getResponse();
        $this->assertSame(200, $originalResponse->getStatusCode());
        $originalContent = json_decode($originalResponse->getContent(), true);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers/' . $scraper->getId() . '/export');

        $exportData = $this->client->getResponse()->getContent();

        $filesystem = new Filesystem();
        $uniqId = uniqid();
        $exportFilePath = sys_get_temp_dir() . "/scraper-export-{$uniqId}.json";
        $filesystem->dumpFile($exportFilePath, $exportData);

        $uploadedExport = new UploadedFile($exportFilePath, "scraper-{$uniqId}.json", 'application/json', test: true);

        $this->client->request(Request::METHOD_GET, '/scrapers/item-scrapers');
        $this->client->submitForm('Import', [
            'item_scraper_importer[file]' => $uploadedExport,
        ]);

        $this->assertResponseIsSuccessful();

        $importedScraper = ScraperFactory::findBy(['name' => 'Complex XPath Scraper']);
        $this->assertNotNull($importedScraper);

        $importedPaths = $importedScraper->getDataPaths();
        $importedCombinedPath = null;
        foreach ($importedPaths as $path) {
            if ($path->getName() === 'Combined') {
                $importedCombinedPath = $path;
            }
        }
        $this->assertNotNull($importedCombinedPath);

        $newHtmlFile = $this->createTestHtmlFile();

        $this->client->request(
            Request::METHOD_POST,
            '/scrapers/item-scrapers/scrap',
            [
                'scraping_item' => [
                    'scraper' => $importedScraper->getId(),
                    'scrapName' => '1',
                    'dataToScrap' => [$importedCombinedPath->getId()],
                ]
            ],
            [
                'scraping_item' => [
                    'file' => $newHtmlFile,
                ]
            ]
        );

        $importedResponse = $this->client->getResponse();
        $this->assertSame(200, $importedResponse->getStatusCode());

        $importedContent = json_decode($importedResponse->getContent(), true);

        $this->assertSame($originalContent['name'], $importedContent['name']);
        $this->assertSame('Part One - Part Two', $originalContent['name']);
    }

    public function test_scraper_preserves_data_path_order(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $scraper = ScraperFactory::createOne([
            'type' => ScraperTypeEnum::TYPE_ITEM,
            'owner' => $user,
        ]);

        $thirdPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Third',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="part3"]/text()',
            'position' => 3,
        ]);

        $firstPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'First',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="part1"]/text()',
            'position' => 1,
        ]);

        $secondPath = PathFactory::createOne([
            'scraper' => $scraper,
            'owner' => $user,
            'name' => 'Second',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'path' => '//span[@class="part2"]/text()',
            'position' => 2,
        ]);

        $dataPaths = $scraper->getDataPaths()->toArray();
        $pathNames = array_map(fn($p) => $p->getName(), $dataPaths);

        $this->assertSame('Third', $pathNames[0]);
        $this->assertSame('First', $pathNames[1]);
        $this->assertSame('Second', $pathNames[2]);
    }
}
