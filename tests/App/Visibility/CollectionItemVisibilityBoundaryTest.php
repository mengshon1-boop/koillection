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
            'title' => 'Test Collection - ' . $visibility,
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
            'title' => 'Test Collection - ' . $visibility,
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
            'name' => 'Test Item - ' . $visibility,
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
            'name' => 'Test Item - ' . $visibility,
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
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection A']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection B']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection C']);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");

        $this->assertResponseIsSuccessful();
        $titles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Collection A', $titles);
        $this->assertNotContains('Internal Collection B', $titles);
        $this->assertNotContains('Private Collection C', $titles);
        $this->assertCount(1, $titles);
    }

    public function test_other_user_sees_public_and_internal_collections_in_list(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection A']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection B']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection C']);

        $this->client->loginUser($userB);
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");

        $this->assertResponseIsSuccessful();
        $titles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Collection A', $titles);
        $this->assertContains('Internal Collection B', $titles);
        $this->assertNotContains('Private Collection C', $titles);
        $this->assertCount(2, $titles);
    }

    public function test_owner_sees_all_collections_in_list(): void
    {
        $userA = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection A']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection B']);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection C']);

        $this->client->loginUser($userA);
        $crawler = $this->client->request(Request::METHOD_GET, '/collections');

        $this->assertResponseIsSuccessful();
        $titles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Collection A', $titles);
        $this->assertContains('Internal Collection B', $titles);
        $this->assertContains('Private Collection C', $titles);
        $this->assertCount(3, $titles);
    }

    // =========================================================================
    // SCENARIO 3: 用户 A 的 private collection/item，用户 B 不能通过快速搜索看到
    // =========================================================================

    public function test_anonymous_search_only_finds_public_items(): void
    {
        $userA = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public Collection']);
        $internalCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Frieren Internal Collection']);
        $privateCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Frieren Private Collection']);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Frieren Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Frieren Internal Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Private Item']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search");
        $crawler = $this->client->submitForm('Submit', [
            'search[term]' => 'Frieren',
        ], 'GET');

        $this->assertResponseIsSuccessful();
        
        $collectionTitles = $crawler->filter('.tab-content[data-tab="collections"] .collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('Frieren Public Collection', $collectionTitles);
        $this->assertNotContains('Frieren Internal Collection', $collectionTitles);
        $this->assertNotContains('Frieren Private Collection', $collectionTitles);
        $this->assertCount(1, $collectionTitles);

        $itemNames = $crawler->filter('.tab-content[data-tab="items"] .collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Frieren Public Item', $itemNames);
        $this->assertNotContains('Frieren Internal Item', $itemNames);
        $this->assertNotContains('Frieren Private Item', $itemNames);
        $this->assertCount(1, $itemNames);
    }

    public function test_other_user_search_finds_public_and_internal_items(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public Collection']);
        $internalCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Frieren Internal Collection']);
        $privateCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Frieren Private Collection']);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Frieren Public Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Frieren Internal Item']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Private Item']);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search");
        $crawler = $this->client->submitForm('Submit', [
            'search[term]' => 'Frieren',
        ], 'GET');

        $this->assertResponseIsSuccessful();
        
        $collectionTitles = $crawler->filter('.tab-content[data-tab="collections"] .collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('Frieren Public Collection', $collectionTitles);
        $this->assertContains('Frieren Internal Collection', $collectionTitles);
        $this->assertNotContains('Frieren Private Collection', $collectionTitles);
        $this->assertCount(2, $collectionTitles);

        $itemNames = $crawler->filter('.tab-content[data-tab="items"] .collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Frieren Public Item', $itemNames);
        $this->assertContains('Frieren Internal Item', $itemNames);
        $this->assertNotContains('Frieren Private Item', $itemNames);
        $this->assertCount(2, $itemNames);
    }

    public function test_anonymous_autocomplete_only_finds_public_items(): void
    {
        $userA = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Frieren Public Collection']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $publicCollection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Frieren Private Item']);
        $publicTag = TagFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'label' => 'Frieren Public Tag']);
        $privateTag = TagFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'label' => 'Frieren Private Tag']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search/autocomplete/frie");

        $this->assertResponseIsSuccessful();
        $content = json_decode($this->client->getResponse()->getContent(), true);
        
        $labels = array_column($content['results'], 'label');
        $this->assertContains('Frieren Public Collection', $labels);
        $this->assertContains('Frieren Public Tag', $labels);
        $this->assertNotContains('Frieren Private Item', $labels);
        $this->assertNotContains('Frieren Private Tag', $labels);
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
            'name' => 'Public Item A',
        ]);
        $publicItem->addTag($tag);

        $internalItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'name' => 'Internal Item B',
        ]);
        $internalItem->addTag($tag);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item C',
        ]);
        $privateItem->addTag($tag);

        \Zenstruck\Foundry\Persistence\save($publicItem);
        \Zenstruck\Foundry\Persistence\save($internalItem);
        \Zenstruck\Foundry\Persistence\save($privateItem);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$tag->getId()}");

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item A', $itemNames);
        $this->assertNotContains('Internal Item B', $itemNames);
        $this->assertNotContains('Private Item C', $itemNames);
        $this->assertCount(1, $itemNames);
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
            'name' => 'Public Item A',
        ]);
        $publicItem->addTag($tag);

        $internalItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'name' => 'Internal Item B',
        ]);
        $internalItem->addTag($tag);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item C',
        ]);
        $privateItem->addTag($tag);

        \Zenstruck\Foundry\Persistence\save($publicItem);
        \Zenstruck\Foundry\Persistence\save($internalItem);
        \Zenstruck\Foundry\Persistence\save($privateItem);

        $this->client->loginUser($userB);
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$tag->getId()}");

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item A', $itemNames);
        $this->assertContains('Internal Item B', $itemNames);
        $this->assertNotContains('Private Item C', $itemNames);
        $this->assertCount(2, $itemNames);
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

    public function test_public_collection_items_visibility_respected_for_anonymous(): void
    {
        $userA = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item A']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item B']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item C']);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item A', $itemNames);
        $this->assertNotContains('Internal Item B', $itemNames);
        $this->assertNotContains('Private Item C', $itemNames);
        $this->assertCount(1, $itemNames);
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

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item A']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item B']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item C']);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$collection->getId()}");

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item A', $itemNames);
        $this->assertContains('Internal Item B', $itemNames);
        $this->assertNotContains('Private Item C', $itemNames);
        $this->assertCount(2, $itemNames);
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
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        
        $this->assertNotContains('Private Child', $collectionTitles);
        $this->assertCount(0, $collectionTitles);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$privateChild->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_nested_collection_items_inherit_parent_visibility(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $internalParent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Parent Collection',
        ]);

        $publicChild = CollectionFactory::createOne([
            'owner' => $userA,
            'parent' => $internalParent,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Child Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicChild,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item in Nested Collection',
        ]);
        refresh($publicChild);
        refresh($publicItem);

        $this->client->loginUser($userB);
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicChild->getId()}");

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item in Nested Collection', $itemNames);
        $this->assertCount(1, $itemNames);
    }

    // =========================================================================
    // SCENARIO 7: 导出时不能带出当前用户无权访问的数据
    // =========================================================================

    public function test_anonymous_cannot_access_tools_export_routes(): void
    {
        $userA = UserFactory::createOne();
        
        CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        $this->client->followRedirects(false);
        
        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseRedirects('/login');

        $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');
        $this->assertResponseRedirects('/login');

        $this->client->request(Request::METHOD_GET, '/tools/export/images');
        $this->assertResponseRedirects('/login');
    }

    public function test_other_user_export_only_contains_their_own_data_not_other_users(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $collectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);
        ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collectionA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User A Public Item',
        ]);

        $collectionB = CollectionFactory::createOne([
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User B Public Collection',
        ]);
        ItemFactory::createOne([
            'owner' => $userB,
            'collection' => $collectionB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User B Public Item',
        ]);

        $this->client->loginUser($userB);
        
        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseIsSuccessful();
        
        $csvContent = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('User B Public Collection', $csvContent);
        $this->assertStringContainsString('User B Public Item', $csvContent);
        $this->assertStringNotContainsString('User A Public Collection', $csvContent);
        $this->assertStringNotContainsString('User A Public Item', $csvContent);
    }

    public function test_owner_export_contains_all_their_own_data_including_private(): void
    {
        $userA = UserFactory::createOne();
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection A',
        ]);
        $internalCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Collection B',
        ]);
        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection C',
        ]);

        ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item 1',
        ]);
        ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item 2',
        ]);

        $this->client->loginUser($userA);
        
        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseIsSuccessful();
        
        $csvContent = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Public Collection A', $csvContent);
        $this->assertStringContainsString('Internal Collection B', $csvContent);
        $this->assertStringContainsString('Private Collection C', $csvContent);
        $this->assertStringContainsString('Public Item 1', $csvContent);
        $this->assertStringContainsString('Private Item 2', $csvContent);
    }

    public function test_printable_list_export_for_owner_includes_all_their_visibility_data(): void
    {
        $userA = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Test Collection',
        ]);

        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item A']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item B']);
        ItemFactory::createOne(['owner' => $userA, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item C']);

        $this->client->loginUser($userA);
        $crawler = $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');

        $this->assertResponseIsSuccessful();
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('Public Item A', $itemNames);
        $this->assertContains('Internal Item B', $itemNames);
        $this->assertContains('Private Item C', $itemNames);
        $this->assertCount(3, $itemNames);
    }

    public function test_printable_list_export_for_user_b_does_not_contain_user_a_data(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $collectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Collection',
        ]);
        ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collectionA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User A Item',
        ]);

        $collectionB = CollectionFactory::createOne([
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User B Collection',
        ]);
        ItemFactory::createOne([
            'owner' => $userB,
            'collection' => $collectionB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User B Item',
        ]);

        $this->client->loginUser($userB);
        $crawler = $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');

        $this->assertResponseIsSuccessful();
        $collectionTitles = $crawler->filter('.collection-title')->each(fn ($node) => $node->text());
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        
        $this->assertContains('User B Collection', $collectionTitles);
        $this->assertContains('User B Item', $itemNames);
        $this->assertNotContains('User A Collection', $collectionTitles);
        $this->assertNotContains('User A Item', $itemNames);
    }
}
