<?php

declare(strict_types=1);

namespace App\Tests\Api\Loan;

use App\Entity\Item;
use App\Entity\Loan;
use App\Tests\ApiTestCase;
use App\Tests\Factory\CollectionFactory;
use App\Tests\Factory\ItemFactory;
use App\Tests\Factory\LoanFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class LoanApiTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;

    public function test_get_loans(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        LoanFactory::createMany(3, ['item' => $item, 'owner' => $user]);

        // Act
        $response = $this->createClientWithCredentials($user)->request('GET', '/api/loans');
        $data = $response->toArray();

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['totalItems']);
        $this->assertCount(3, $data['member']);
        $this->assertMatchesResourceCollectionJsonSchema(Loan::class);
    }

    public function test_get_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('GET', '/api/loans/' . $loan->getId());

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Loan::class);
        $this->assertJsonContains([
            'id' => $loan->getId()
        ]);
    }

    public function test_get_loan_item(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('GET', '/api/loans/' . $loan->getId() . '/item');

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Item::class);
        $this->assertJsonContains([
            'id' => $item->getId()
        ]);
    }

    public function test_post_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('POST', '/api/loans', ['json' => [
            'lentTo' => 'Someone',
            'lentAt' => '2022-10-01 00:00:00',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Loan::class);
        $this->assertJsonContains([
            'lentTo' => 'Someone',
            'item' => '/api/items/' . $item->getId(),
        ]);
    }

    public function test_put_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'lentTo' => 'Someone', 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('PUT', '/api/loans/' . $loan->getId(), ['json' => [
            'lentTo' => 'Someone else',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Loan::class);
        $this->assertJsonContains([
            'id' => $loan->getId(),
            'lentTo' => 'Someone else',
            'item' => '/api/items/' . $item->getId(),
        ]);
    }

    public function test_patch_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'lentTo' => 'Someone', 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('PATCH', '/api/loans/' . $loan->getId(), [
            'headers' => ['Content-Type: application/merge-patch+json'],
            'json' => [
                'lentTo' => 'Someone else',
            ],
        ]);

        // Assert
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Loan::class);
        $this->assertJsonContains([
            'id' => $loan->getId(),
            'item' => '/api/items/' . $item->getId(),
            'lentTo' => 'Someone else',
        ]);
    }

    public function test_delete_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'lentTo' => 'Someone', 'owner' => $user]);

        // Act
        $this->createClientWithCredentials($user)->request('DELETE', '/api/loans/' . $loan->getId());

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function test_cannot_post_loan_when_not_enough_quantity(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user, 'quantity' => 2]);

        LoanFactory::createOne(['item' => $item, 'owner' => $user, 'lentTo' => 'Person A']);
        LoanFactory::createOne(['item' => $item, 'owner' => $user, 'lentTo' => 'Person B']);
        LoanFactory::assert()->count(2);

        // Act - Try to create a third loan
        $response = $this->createClientWithCredentials($user)->request('POST', '/api/loans', ['json' => [
            'lentTo' => 'Person C',
            'lentAt' => '2022-10-01 00:00:00',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        // Assert
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        LoanFactory::assert()->count(2);
    }

    public function test_patch_loan_returned_is_idempotent(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'lentTo' => 'Someone', 'owner' => $user, 'returnedAt' => null]);

        // Act - First patch to mark as returned
        $firstReturnDate = new \DateTimeImmutable('2024-01-15 10:00:00');
        $this->createClientWithCredentials($user)->request('PATCH', '/api/loans/' . $loan->getId(), [
            'headers' => ['Content-Type: application/merge-patch+json'],
            'json' => [
                'returnedAt' => $firstReturnDate->format('Y-m-d H:i:s'),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($loan);
        $firstReturnedAt = $loan->getReturnedAt();
        $this->assertNotNull($firstReturnedAt);

        // Act - Second patch with different date (should NOT change)
        $secondReturnDate = new \DateTimeImmutable('2024-01-20 14:00:00');
        $this->createClientWithCredentials($user)->request('PATCH', '/api/loans/' . $loan->getId(), [
            'headers' => ['Content-Type: application/merge-patch+json'],
            'json' => [
                'returnedAt' => $secondReturnDate->format('Y-m-d H:i:s'),
            ],
        ]);

        // Assert - MUST be the same as first returnedAt, not changed
        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($loan);
        $this->assertSame(
            $firstReturnedAt->getTimestamp(),
            $loan->getReturnedAt()->getTimestamp(),
            'Second PATCH should NOT change the returnedAt of an already returned loan'
        );
    }

    public function test_put_loan_returned_is_idempotent(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user]);
        $loan = LoanFactory::createOne(['item' => $item, 'lentTo' => 'Someone', 'owner' => $user, 'returnedAt' => null]);

        // Act - First PUT to mark as returned
        $firstReturnDate = new \DateTimeImmutable('2024-01-15 10:00:00');
        $this->createClientWithCredentials($user)->request('PUT', '/api/loans/' . $loan->getId(), [
            'json' => [
                'lentTo' => 'Someone',
                'lentAt' => '2024-01-10 00:00:00',
                'returnedAt' => $firstReturnDate->format('Y-m-d H:i:s'),
                'item' => '/api/items/' . $item->getId(),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($loan);
        $firstReturnedAt = $loan->getReturnedAt();
        $this->assertNotNull($firstReturnedAt);

        // Act - Second PUT with different returnedAt date
        $secondReturnDate = new \DateTimeImmutable('2024-01-20 14:00:00');
        $this->createClientWithCredentials($user)->request('PUT', '/api/loans/' . $loan->getId(), [
            'json' => [
                'lentTo' => 'Someone',
                'lentAt' => '2024-01-10 00:00:00',
                'returnedAt' => $secondReturnDate->format('Y-m-d H:i:s'),
                'item' => '/api/items/' . $item->getId(),
            ],
        ]);

        // Assert - returnedAt MUST remain unchanged
        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($loan);
        $this->assertSame(
            $firstReturnedAt->getTimestamp(),
            $loan->getReturnedAt()->getTimestamp(),
            'Second PUT should NOT change the returnedAt of an already returned loan'
        );
    }

    public function test_cannot_post_duplicate_active_loan(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $collection = CollectionFactory::createOne(['owner' => $user]);
        $item = ItemFactory::createOne(['collection' => $collection, 'owner' => $user, 'quantity' => 5]);

        // First POST - should succeed
        $this->createClientWithCredentials($user)->request('POST', '/api/loans', ['json' => [
            'lentTo' => 'Person A',
            'lentAt' => '2024-05-01 10:00:00',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        $this->assertResponseIsSuccessful();
        LoanFactory::assert()->count(1);

        // Second POST with EXACT same data - should fail (duplicate)
        $this->createClientWithCredentials($user)->request('POST', '/api/loans', ['json' => [
            'lentTo' => 'Person A',
            'lentAt' => '2024-05-01 10:00:00',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        // Assert - Should be 422 Unprocessable Entity
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        LoanFactory::assert()->count(1);

        // But different date should work
        $this->createClientWithCredentials($user)->request('POST', '/api/loans', ['json' => [
            'lentTo' => 'Person A',
            'lentAt' => '2024-05-02 10:00:00',
            'item' => '/api/items/' . $item->getId(),
        ]]);

        $this->assertResponseIsSuccessful();
        LoanFactory::assert()->count(2);
    }
}
