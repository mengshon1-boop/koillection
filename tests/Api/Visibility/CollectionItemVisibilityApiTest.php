<?php

declare(strict_types=1);

namespace App\Tests\Api\Visibility;

use App\Entity\Collection;
use App\Entity\Item;
use App\Enum\VisibilityEnum;
use App\Tests\ApiTestCase;
use App\Tests\Factory\CollectionFactory;
use App\Tests\Factory\ItemFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;
use function Zenstruck\Foundry\Persistence\refresh;

class CollectionItemVisibilityApiTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;

    // =========================================================================
    // 正向场景：用户可以访问自己的所有资源
    // =========================================================================

    public function test_owner_can_access_own_public_collection_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/collections/' . $collection->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['title' => 'Public Collection']);
    }

    public function test_owner_can_access_own_internal_collection_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Collection',
        ]);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/collections/' . $collection->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['title' => 'Internal Collection']);
    }

    public function test_owner_can_access_own_private_collection_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/collections/' . $collection->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['title' => 'Private Collection']);
    }

    public function test_owner_can_access_own_public_item_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        $item = ItemFactory::createOne([
            'owner' => $user,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($item);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/items/' . $item->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['name' => 'Public Item']);
    }

    public function test_owner_can_access_own_private_item_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        $item = ItemFactory::createOne([
            'owner' => $user,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($item);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/items/' . $item->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['name' => 'Private Item']);
    }

    public function test_owner_can_list_all_own_collections_via_api(): void
    {
        $user = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $user, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'title' => 'Public Collection A']);
        CollectionFactory::createOne(['owner' => $user, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'title' => 'Internal Collection B']);
        CollectionFactory::createOne(['owner' => $user, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'title' => 'Private Collection C']);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/collections');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        
        $titles = array_column($data['member'], 'title');
        $this->assertContains('Public Collection A', $titles);
        $this->assertContains('Internal Collection B', $titles);
        $this->assertContains('Private Collection C', $titles);
    }

    public function test_owner_can_list_all_own_items_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC]);
        
        ItemFactory::createOne(['owner' => $user, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item A']);
        ItemFactory::createOne(['owner' => $user, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL, 'name' => 'Internal Item B']);
        ItemFactory::createOne(['owner' => $user, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item C']);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        
        $names = array_column($data['member'], 'name');
        $this->assertContains('Public Item A', $names);
        $this->assertContains('Internal Item B', $names);
        $this->assertContains('Private Item C', $names);
    }

    public function test_owner_can_access_own_collection_items_subresource_via_api(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Test Collection',
        ]);
        
        ItemFactory::createOne(['owner' => $user, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC, 'name' => 'Public Item']);
        ItemFactory::createOne(['owner' => $user, 'collection' => $collection, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE, 'name' => 'Private Item']);

        $response = $this->createClientWithCredentials($user)->request('GET', '/api/collections/' . $collection->getId() . '/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $data['totalItems']);
        
        $names = array_column($data['member'], 'name');
        $this->assertContains('Public Item', $names);
        $this->assertContains('Private Item', $names);
    }

    // =========================================================================
    // 负向场景：用户 B 不能通过详情访问用户 A 的资源
    // =========================================================================

    public function test_cannot_get_another_user_collection_detail_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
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

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $publicCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $internalCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $privateCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_cannot_get_another_user_item_detail_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($publicItem);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($privateItem);

        $this->createClientWithCredentials($userB)->request('GET', '/api/items/' . $publicItem->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userB)->request('GET', '/api/items/' . $privateItem->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // 负向场景：用户 B 不能通过列表访问用户 A 的资源
    // =========================================================================

    public function test_cannot_list_another_user_collections_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        CollectionFactory::createMany(3, [
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        CollectionFactory::createMany(2, [
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/collections');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $data['totalItems']);
        $this->assertCount(2, $data['member']);
    }

    public function test_cannot_list_another_user_items_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collectionA = CollectionFactory::createOne(['owner' => $userA]);
        $collectionB = CollectionFactory::createOne(['owner' => $userB]);

        ItemFactory::createMany(5, [
            'collection' => $collectionA,
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);
        ItemFactory::createMany(3, [
            'collection' => $collectionB,
            'owner' => $userB,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        $this->assertCount(3, $data['member']);
    }

    // =========================================================================
    // 负向场景：用户 B 不能通过 collection 子资源访问用户 A 的 items
    // =========================================================================

    public function test_cannot_get_another_user_collection_items_subresource_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Collection',
        ]);

        ItemFactory::createMany(3, [
            'collection' => $collectionA,
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $collectionA->getId() . '/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $data['totalItems']);
        $this->assertCount(0, $data['member']);
    }

    public function test_cannot_get_another_user_collection_children_subresource_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $parentA = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'User A Parent',
        ]);

        CollectionFactory::createMany(3, [
            'parent' => $parentA,
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $parentA->getId() . '/children');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $data['totalItems']);
        $this->assertCount(0, $data['member']);
    }

    // =========================================================================
    // 嵌套可见性测试
    // =========================================================================

    public function test_nested_collection_children_not_accessible_via_api_if_parent_private(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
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

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $publicChild->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userA)->request('GET', '/api/collections/' . $publicChild->getId());
        $this->assertResponseIsSuccessful();
    }

    public function test_nested_items_not_accessible_via_api_if_parent_collection_private(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $publicItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $privateCollection,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'name' => 'Public Item',
        ]);
        refresh($publicItem);

        $this->assertSame(VisibilityEnum::VISIBILITY_PRIVATE, $publicItem->getFinalVisibility());

        $this->createClientWithCredentials($userB)->request('GET', '/api/items/' . $publicItem->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userA)->request('GET', '/api/items/' . $publicItem->getId());
        $this->assertResponseIsSuccessful();
    }

    // =========================================================================
    // 修改操作的 API 防护
    // =========================================================================

    public function test_cannot_update_another_user_collection_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'title' => 'Original Title',
        ]);

        $this->createClientWithCredentials($userB)->request('PUT', '/api/collections/' . $collection->getId(), [
            'json' => [
                'title' => 'Hacked Title',
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        refresh($collection);
        $this->assertSame('Original Title', $collection->getTitle());
    }

    public function test_cannot_delete_another_user_collection_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'title' => 'Test Collection',
        ]);

        $this->createClientWithCredentials($userB)->request('DELETE', '/api/collections/' . $collection->getId());

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        CollectionFactory::assert()->count(1);
    }

    public function test_cannot_update_another_user_item_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne(['owner' => $userA]);
        $item = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'name' => 'Original Name',
        ]);
        refresh($item);

        $this->createClientWithCredentials($userB)->request('PUT', '/api/items/' . $item->getId(), [
            'json' => [
                'name' => 'Hacked Name',
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        refresh($item);
        $this->assertSame('Original Name', $item->getName());
    }

    public function test_cannot_delete_another_user_item_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne(['owner' => $userA]);
        $item = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'name' => 'Test Item',
        ]);
        refresh($item);

        $this->createClientWithCredentials($userB)->request('DELETE', '/api/items/' . $item->getId());

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        ItemFactory::assert()->count(1);
    }

    public function test_cannot_create_collection_in_another_user_parent_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'title' => 'User A Collection',
        ]);

        $this->createClientWithCredentials($userB)->request('POST', '/api/collections/', [
            'json' => [
                'title' => 'New Collection',
                'parent' => '/api/collections/' . $collectionA->getId(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_cannot_create_item_in_another_user_collection_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collectionA = CollectionFactory::createOne([
            'owner' => $userA,
            'title' => 'User A Collection',
        ]);

        $this->createClientWithCredentials($userB)->request('POST', '/api/items/', [
            'json' => [
                'name' => 'New Item',
                'collection' => '/api/collections/' . $collectionA->getId(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // =========================================================================
    // 不可认证用户的 API 访问测试
    // =========================================================================

    public function test_anonymous_cannot_access_protected_api_endpoints(): void
    {
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne([
            'owner' => $user,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $client = static::createClient();
        
        $client->request('GET', '/api/collections');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('GET', '/api/items');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('GET', '/api/collections/' . $collection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_can_access_api_docs_without_authentication(): void
    {
        $client = static::createClient();
        
        $client->request('GET', '/api/docs');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/api');
        $this->assertResponseIsSuccessful();
    }
}
