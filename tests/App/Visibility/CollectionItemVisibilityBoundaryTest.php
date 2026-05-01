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
    // SCENARIO 1: public/shared collection 下 item 正向访问场景
    // =========================================================================

    public function test_other_user_can_access_another_user_public_collection(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item - Visible',
        ]);
        refresh($publicItem);

        $this->client->loginUser($userB);
        
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->assertResponseIsSuccessful();
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('User A Public Collection', $collectionTitles);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicCollection->getId()}");
        $this->assertResponseIsSuccessful();
        
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Item - Visible', $itemNames);
    }

    public function test_other_user_can_access_another_user_public_item_detail(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item Detail',
        ]);
        refresh($publicItem);

        $this->client->loginUser($userB);
        
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$publicItem->getId()}");
        $this->assertResponseIsSuccessful();
    }

    public function test_anonymous_can_access_another_user_public_collection_and_item(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($publicItem);

        $this->client->followRedirects(false);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->assertResponseIsSuccessful();
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('User A Public Collection', $collectionTitles);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicCollection->getId()}");
        $this->assertResponseIsSuccessful();

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$publicItem->getId()}");
        $this->assertResponseIsSuccessful();
    }

    public function test_logged_in_user_can_access_another_user_internal_collection(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $internalCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'User A Internal Collection',
        ]);

        $internalItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $internalCollection,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'name' => 'Internal Item',
        ]);
        refresh($internalItem);

        $this->client->loginUser($userB);
        
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->assertResponseIsSuccessful();
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('User A Internal Collection', $collectionTitles);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$internalCollection->getId()}");
        $this->assertResponseIsSuccessful();
    }

    // =========================================================================
    // SCENARIO 2: private item 在详情、列表、collection items 里都不可见
    // =========================================================================

    public function test_other_user_cannot_see_private_items_in_public_collection(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item - Visible',
        ]);
        refresh($publicItem);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item - Hidden',
        ]);
        refresh($privateItem);

        $this->client->loginUser($userB);
        
        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicCollection->getId()}");
        $this->assertResponseIsSuccessful();

        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Item - Visible', $itemNames);
        $this->assertNotContains('Private Item - Hidden', $itemNames);
        $this->assertCount(1, $itemNames);
    }

    public function test_anonymous_cannot_see_private_or_internal_items_in_public_collection(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Public Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item - Visible',
        ]);
        refresh($publicItem);

        $internalItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'name' => 'Internal Item - Hidden for Anonymous',
        ]);
        refresh($internalItem);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item - Hidden',
        ]);
        refresh($privateItem);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicCollection->getId()}");
        $this->assertResponseIsSuccessful();

        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Item - Visible', $itemNames);
        $this->assertNotContains('Internal Item - Hidden for Anonymous', $itemNames);
        $this->assertNotContains('Private Item - Hidden', $itemNames);
        $this->assertCount(1, $itemNames);
    }

    public function test_other_user_cannot_access_private_item_detail(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);
        
        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($privateItem);

        $this->client->loginUser($userB);
        
        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/items/{$privateItem->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_anonymous_cannot_access_private_collection_detail(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        
        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $this->client->followRedirects(false);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $this->assertResponseIsSuccessful();
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        $this->assertNotContains('Private Collection', $collectionTitles);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$privateCollection->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // SCENARIO 3: 导出测试 - CSV、images 不能带出敏感数据
    // =========================================================================

    public function test_anonymous_cannot_access_export_routes(): void
    {
        $this->client->followRedirects(false);

        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertResponseRedirects('/login');

        $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');
        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertResponseRedirects('/login');

        $this->client->request(Request::METHOD_GET, '/tools/export/images');
        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertResponseRedirects('/login');
    }

    public function test_user_b_export_does_not_contain_user_a_sensitive_data(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

        $privateCollectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'User A Private Collection',
        ]);

        $privateItemA = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $privateCollectionA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'User A Private Item',
        ]);
        refresh($privateItemA);

        $privateTagA = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'label' => 'User A Private Tag',
        ]);

        $publicCollectionB = CollectionFactory::createOne([
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User B Public Collection',
        ]);

        $publicItemB = ItemFactory::createOne([
            'owner' => $userB,
            'collection' => $publicCollectionB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User B Public Item',
        ]);
        refresh($publicItemB);

        $this->client->loginUser($userB);

        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseIsSuccessful();
        
        $csvContent = $this->client->getResponse()->getContent();

        $this->assertStringContainsString('User B Public Collection', $csvContent);
        $this->assertStringContainsString('User B Public Item', $csvContent);

        $this->assertStringNotContainsString('User A Private Collection', $csvContent);
        $this->assertStringNotContainsString('User A Private Item', $csvContent);
        $this->assertStringNotContainsString('User A Private Tag', $csvContent);
    }

    public function test_user_b_printable_list_does_not_contain_user_a_data(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

        $privateCollectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'User A Private Collection',
        ]);

        $privateItemA = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $privateCollectionA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'User A Private Item',
        ]);
        refresh($privateItemA);

        $publicCollectionB = CollectionFactory::createOne([
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User B Public Collection',
        ]);

        $publicItemB = ItemFactory::createOne([
            'owner' => $userB,
            'collection' => $publicCollectionB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'User B Public Item',
        ]);
        refresh($publicItemB);

        $this->client->loginUser($userB);

        $crawler = $this->client->request(Request::METHOD_GET, '/tools/export/printable-list');
        $this->assertResponseIsSuccessful();

        $collectionTitles = $crawler->filter('.collection-title')->each(fn ($node) => $node->text());
        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());

        $this->assertContains('User B Public Collection', $collectionTitles);
        $this->assertContains('User B Public Item', $itemNames);

        $this->assertNotContains('User A Private Collection', $collectionTitles);
        $this->assertNotContains('User A Private Item', $itemNames);
    }

    public function test_owner_export_contains_all_their_own_data_including_private(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        $internalCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Collection',
        ]);

        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($publicItem);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($privateItem);

        $this->client->loginUser($userA);

        $this->client->request(Request::METHOD_GET, '/tools/export/csv');
        $this->assertResponseIsSuccessful();
        
        $csvContent = $this->client->getResponse()->getContent();

        $this->assertStringContainsString('Public Collection', $csvContent);
        $this->assertStringContainsString('Internal Collection', $csvContent);
        $this->assertStringContainsString('Private Collection', $csvContent);
        $this->assertStringContainsString('Public Item', $csvContent);
        $this->assertStringContainsString('Private Item', $csvContent);
    }

    // =========================================================================
    // SCENARIO 4: Tag 页面可见性
    // =========================================================================

    public function test_other_user_cannot_see_private_items_in_tag_page(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $publicTag = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'label' => 'Public Tag',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item With Tag',
        ]);
        $publicItem->addTag($publicTag);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item With Tag',
        ]);
        $privateItem->addTag($publicTag);

        \Zenstruck\Foundry\Persistence\save($publicItem);
        \Zenstruck\Foundry\Persistence\save($privateItem);

        $this->client->loginUser($userB);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$publicTag->getId()}");
        $this->assertResponseIsSuccessful();

        $itemNames = $crawler->filter('.collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Item With Tag', $itemNames);
        $this->assertNotContains('Private Item With Tag', $itemNames);
        $this->assertCount(1, $itemNames);
    }

    public function test_other_user_cannot_access_private_tag(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

        $privateTag = TagFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'label' => 'Private Tag',
        ]);

        $this->client->loginUser($userB);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/tags/{$privateTag->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // SCENARIO 5: 嵌套 collection 可见性
    // =========================================================================

    public function test_private_parent_collection_hides_all_children(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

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
        refresh($publicChild);

        $this->assertSame(VisibilityEnum::VISIBILITY_PRIVATE, $publicChild->getFinalVisibility());

        $this->client->loginUser($userB);

        $crawler = $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections");
        $collectionTitles = $crawler->filter('.collection-element h3')->each(fn ($node) => $node->text());
        
        $this->assertNotContains('Private Parent', $collectionTitles);
        $this->assertNotContains('Public Child', $collectionTitles);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/collections/{$publicChild->getId()}");
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // SCENARIO 6: 搜索可见性
    // =========================================================================

    public function test_other_user_search_only_finds_visible_items(): void
    {
        $userA = UserFactory::createOne(['username' => 'user_a']);
        $userB = UserFactory::createOne(['username' => 'user_b']);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Test Collection',
        ]);

        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Test Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Test Item',
        ]);
        refresh($publicItem);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $publicCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Test Item',
        ]);
        refresh($privateItem);

        $this->client->loginUser($userB);

        $this->client->request(Request::METHOD_GET, "/user/{$userA->getUsername()}/search");
        $crawler = $this->client->submitForm('Submit', [
            'search[term]' => 'Test',
        ], 'GET');

        $this->assertResponseIsSuccessful();

        $collectionTitles = $crawler->filter('.tab-content[data-tab="collections"] .collection-element h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Test Collection', $collectionTitles);
        $this->assertNotContains('Private Test Collection', $collectionTitles);

        $itemNames = $crawler->filter('.tab-content[data-tab="items"] .collection-item h3')->each(fn ($node) => $node->text());
        $this->assertContains('Public Test Item', $itemNames);
        $this->assertNotContains('Private Test Item', $itemNames);
    }
}
