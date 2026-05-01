<?php

declare(strict_types=1);

namespace App\Tests\App\Visibility;

use App\Enum\VisibilityEnum;
use App\Tests\AppTestCase;
use App\Tests\Factory\CollectionFactory;
use App\Tests\Factory\ItemFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;
use function Zenstruck\Foundry\Persistence\refresh;

class CollectionItemVisibilityBoundaryTest extends AppTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->followRedirects();
    }

    // =========================================================================
    // SCENARIO 1: 用户 A 的 private collection/item，用户 B 不能通过详情页看到
    // =========================================================================

    #[TestWith(['private', false])]
    #[TestWith(['internal', false])]
    #[TestWith(['public', true])]
    public function test_anonymous_cannot_access_private_collection_detail(string $visibility, bool $shouldSucceed): void
    {
        $userA = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => $visibility,
            'title' => 'Test Collection',
        ]);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        if ($shouldSucceed) {
            $this->assertResponseIsSuccessful();
        } else {
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    #[TestWith(['private', false])]
    #[TestWith(['internal', true])]
    #[TestWith(['public', true])]
    public function test_other_user_cannot_access_private_collection_detail(string $visibility, bool $shouldSucceed): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => $visibility,
            'title' => 'Test Collection',
        ]);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        if ($shouldSucceed) {
            $this->assertResponseIsSuccessful();
        } else {
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    #[TestWith(['private', false])]
    #[TestWith(['internal', false])]
    #[TestWith(['public', true])]
    public function test_anonymous_cannot_access_private_item_detail(string $visibility, bool $shouldSucceed): void
    {
        $userA = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        $item = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => $visibility,
            'name' => 'Test Item',
        ]);
        refresh($item);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$item->getId()}");

        if ($shouldSucceed) {
            $this->assertResponseIsSuccessful();
        } else {
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    #[TestWith(['private', false])]
    #[TestWith(['internal', true])]
    #[TestWith(['public', true])]
    public function test_other_user_cannot_access_private_item_detail(string $visibility, bool $shouldSucceed): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        $item = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => $visibility,
            'name' => 'Test Item',
        ]);
        refresh($item);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$item->getId()}");

        if ($shouldSucceed) {
            $this->assertResponseIsSuccessful();
        } else {
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    // =========================================================================
    // SCENARIO 2: 用户 A 的 private collection/item，用户 B 不能通过列表页看到
    // =========================================================================

    public function test_anonymous_only_sees_public_collections_in_list(): void
    {
        $userA = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection']);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.collection-element'));
    }

    public function test_other_user_sees_public_and_internal_collections_in_list(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection']);

        $this->client->loginUser($userB);
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.collection-element'));
    }

    public function test_owner_sees_all_collections_in_list(): void
    {
        $userA = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection']);

        $this->client->loginUser($userA);
        $crawler = $this->client->request(Request::METHOD_GET, '/collections');

        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $crawler->filter('.collection-element'));
    }

    // =========================================================================
    // SCENARIO 3: 用户 A 的 private collection/item，用户 B 不能通过快速搜索看到
    // =========================================================================

    public function test_anonymous_search_only_finds_public_items(): void
    {
        $userA = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public']);
        $internalCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Frieren Internal']);
        $privateCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Frieren Private']);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Frieren Item Public']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Frieren Item Internal']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Item Private']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search");
        $crawler = $this->client->submitForm('Submit', [
            'search[term]' => 'Frieren',
        ], 'GET');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Collections (1)', $crawler->filter('.tab')->eq(1)->text());
        $this->assertSame('Items (1)', $crawler->filter('.tab')->eq(0)->text());
    }

    public function test_other_user_search_finds_public_and_internal_items(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public']);
        $internalCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Frieren Internal']);
        $privateCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Frieren Private']);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Frieren Item Public']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Frieren Item Internal']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Item Private']);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search");
        $crawler = $this->client->submitForm('Submit', [
            'search[term]' => 'Frieren',
        ], 'GET');

        $this->assertResponseIsSuccessful();
        $this->assertSame('Collections (2)', $crawler->filter('.tab')->eq(1)->text());
        $this->assertSame('Items (2)', $crawler->filter('.tab')->eq(0)->text());
    }

    public function test_anonymous_autocomplete_only_finds_public_items(): void
    {
        $userA = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Item Private']);
        $publicTag = TagFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'label' => 'Frieren Tag Public']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search/autocomplete/frie");

        $this->assertResponseIsSuccessful();
        $content = json_decode($this->client->getResponse()->getContent(), true);
        
        $this->assertSame(2, $content['totalResultsCounter']);
        
        $labels = array_column($content['results'], 'label');
        $this->assertContains('Frieren Public', $labels);
        $this->assertContains('Frieren Tag Public', $labels);
        $this->assertNotContains('Frieren Item Private', $labels);
    }

    // =========================================================================
    // SCENARIO 4: 用户 A 的 private collection/item，用户 B 不能通过 tag 页面看到
    // =========================================================================

    public function test_anonymous_tag_page_only_shows_public_items(): void
    {
        $userA = UserFactory::createOne();
        $tag = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'label' => 'Test Tag',
        ]);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        $publicItem->addTag($tag);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        $privateItem->addTag($tag);

        \Zenstruck\Foundry\Persistence\save($publicItem);
        \Zenstruck\Foundry\Persistence\save($privateItem);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$tag->getId()}");

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.collection-item'));
        $this->assertSame('Public Item', $crawler->filter('.collection-item h3')->text());
    }

    public function test_other_user_tag_page_shows_public_and_internal_items(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        $tag = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'label' => 'Test Tag',
        ]);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        $publicItem->addTag($tag);

        $internalItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'name' => 'Internal Item',
        ]);
        $internalItem->addTag($tag);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        $privateItem->addTag($tag);

        \Zenstruck\Foundry\Persistence\save($publicItem);
        \Zenstruck\Foundry\Persistence\save($internalItem);
        \Zenstruck\Foundry\Persistence\save($privateItem);

        $this->client->loginUser($userB);
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$tag->getId()}");

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.collection-item'));
    }

    public function test_anonymous_cannot_access_private_tag(): void
    {
        $userA = UserFactory::createOne();
        $tag = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'label' => 'Private Tag',
        ]);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$tag->getId()}");

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // SCENARIO 5: public/shared collection 下的 item 可以按预期访问
    // =========================================================================

    public function test_public_collection_items_visibility_respected(): void
    {
        $userA = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.collection-item'));
    }

    public function test_internal_collection_items_visibility_for_logged_in_user(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item']);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.collection-item'));
    }

    // =========================================================================
    // SCENARIO 6: 嵌套 collection 的可见性不要让子 item 意外泄露
    // =========================================================================

    public function test_private_parent_collection_hides_children_even_if_they_are_public(): void
    {
        $userA = UserFactory::createOne();
        
        $privateParent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Parent',
        ]);

        $publicChild = CollectionFactory::createOne([
            'owner' => $userA,
            'parent' => $privateParent,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Child',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicChild,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item in Public Child',
        ]);
        refresh($publicChild);
        refresh($publicItem);

        $this->assertSame(VisibilityEnum::VISIBILITY_PRIVATE, $publicChild->getFinalVisibility());
        $this->assertSame(VisibilityEnum::VISIBILITY_PRIVATE, $publicItem->getFinalVisibility());

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$privateParent->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicChild->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$publicItem->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_internal_parent_collection_makes_children_final_visibility_internal(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $internalParent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Parent',
        ]);

        $publicChild = CollectionFactory::createOne([
            'owner' => $userA,
            'parent' => $internalParent,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Child',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicChild,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($publicChild);
        refresh($publicItem);

        $this->assertSame(VisibilityEnum::VISIBILITY_INTERNAL, $publicChild->getFinalVisibility());
        $this->assertSame(VisibilityEnum::VISIBILITY_INTERNAL, $publicItem->getFinalVisibility());

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicChild->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicChild->getId()}");
        $this->assertResponseIsSuccessful();
    }

    public function test_nested_private_collection_not_accessible_by_anonymous(): void
    {
        $userA = UserFactory::createOne();
        
        $publicParent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Parent',
        ]);

        $privateChild = CollectionFactory::createOne([
            'owner' => $userA,
            'parent' => $publicParent,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Child',
        ]);

        ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $privateChild,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Item in Private Child',
        ]);
        refresh($privateChild);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicParent->getId()}");

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('.collection-element'));

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$privateChild->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // SCENARIO 7: 导出时不能带出当前用户无权访问的数据
    // =========================================================================

    public function test_csv_export_only_contains_visible_items_for_owner(): void
    {
        $userA = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Test Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item']);

        $this->client->loginUser($userA);
        $this->client->request(Request::METHOD_GET, '/tools/export/csv');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Public Item', $content);
        $this->assertStringContainsString('Internal Item', $content);
        $this->assertStringContainsString('Private Item', $content);
    }

    public function test_printable_list_export_contains_all_visible_items(): void
    {
        $userA = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Test Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item']);

        $this->client->loginUser($userA);
        $crawler = $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.collection-item'));
    }
}
