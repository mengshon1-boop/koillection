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
    // SCENARIO 1: 用户 A 的 private collection/item，用户 B 不能通过 API 看到
    // =========================================================================

    public function test_cannot_get_another_user_private_collection_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $internalCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_INTERNAL,
            'title' => 'Internal Collection',
        ]);

        $publicCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Collection',
        ]);

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $privateCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $internalCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $publicCollection->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_cannot_get_another_user_private_item_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($privateItem);

        $this->createClientWithCredentials($userB)->request('GET', '/api/items/' . $privateItem->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_cannot_list_another_user_collections_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        CollectionFactory::createMany(3, ['owner' => $userA]);
        CollectionFactory::createMany(2, ['owner' => $userB]);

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

        ItemFactory::createMany(5, ['collection' => $collectionA, 'owner' => $userA]);
        ItemFactory::createMany(3, ['collection' => $collectionB, 'owner' => $userB]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        $this->assertCount(3, $data['member']);
    }

    // =========================================================================
    // SCENARIO 2: 嵌套 collection 的 API 可见性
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

        $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $publicChild->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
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
    }

    // =========================================================================
    // SCENARIO 3: API 子资源的可见性
    // =========================================================================

    public function test_cannot_get_another_user_collection_items_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        ItemFactory::createMany(3, [
            'collection' => $collection,
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $collection->getId() . '/items');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $data['totalItems']);
        $this->assertCount(0, $data['member']);
        $this->assertMatchesResourceCollectionJsonSchema(Item::class);
    }

    public function test_cannot_get_another_user_collection_children_via_api(): void
    {
        $userA = UserFactory::createOne();
        $userB = UserFactory::createOne();
        
        $parent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        CollectionFactory::createMany(3, [
            'parent' => $parent,
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $response = $this->createClientWithCredentials($userB)->request('GET', '/api/collections/' . $parent->getId() . '/children');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $data['totalItems']);
        $this->assertCount(0, $data['member']);
        $this->assertMatchesResourceCollectionJsonSchema(Collection::class);
    }

    // =========================================================================
    // SCENARIO 4: 所有者可以正常访问自己的资源
    // =========================================================================

    public function test_owner_can_access_own_private_collection_via_api(): void
    {
        $userA = UserFactory::createOne();
        
        $privateCollection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'title' => 'Private Collection',
        ]);

        $response = $this->createClientWithCredentials($userA)->request('GET', '/api/collections/' . $privateCollection->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['title' => 'Private Collection']);
    }

    public function test_owner_can_access_own_private_item_via_api(): void
    {
        $userA = UserFactory::createOne();
        
        $collection = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $privateItem = ItemFactory::createOne([
            'owner' => $userA,
            'collection' => $collection,
            'visibility' => VisibilityEnum::VISIBILITY_PRIVATE,
            'name' => 'Private Item',
        ]);
        refresh($privateItem);

        $response = $this->createClientWithCredentials($userA)->request('GET', '/api/items/' . $privateItem->getId());
        
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['name' => 'Private Item']);
    }

    public function test_owner_can_list_all_own_collections_via_api(): void
    {
        $userA = UserFactory::createOne();
        
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PUBLIC]);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_INTERNAL]);
        CollectionFactory::createOne(['owner' => $userA, 'visibility' => VisibilityEnum::VISIBILITY_PRIVATE]);

        $response = $this->createClientWithCredentials($userA)->request('GET', '/api/collections');
        $data = $response->toArray();

        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        $this->assertCount(3, $data['member']);
    }

    // =========================================================================
    // SCENARIO 5: 尝试修改他人资源的 API 防护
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
    // SCENARIO 6: 嵌套可见性计算验证
    // =========================================================================

    public function test_nested_visibility_propagation_via_api(): void
    {
        $userA = UserFactory::createOne();
        
        $parent = CollectionFactory::createOne([
            'owner' => $userA,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Parent',
        ]);

        $child = CollectionFactory::createOne([
            'owner' => $userA,
            'parent' => $parent,
            'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            'title' => 'Public Child',
        ]);
        refresh($child);

        $this->assertSame(VisibilityEnum::VISIBILITY_PUBLIC, $child->getFinalVisibility());

        $parent->setVisibility(VisibilityEnum::VISIBILITY_PRIVATE);
        \Zenstruck\Foundry\Persistence\save($parent);
        refresh($child);

        $this->assertSame(VisibilityEnum::VISIBILITY_PRIVATE, $child->getFinalVisibility());

        $response = $this->createClientWithCredentials($userA)->request('GET', '/api/collections/' . $child->getId());
        $this->assertResponseIsSuccessful();
    }
}
