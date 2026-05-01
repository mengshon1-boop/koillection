<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Item;
use App\Entity\Loan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class ItemSufficientQuantityValidator extends ConstraintValidator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    #[\Override]
    public function validate($value, Constraint $constraint): void
    {
        if (!$constraint instanceof ItemSufficientQuantity) {
            throw new UnexpectedTypeException($constraint, ItemSufficientQuantity::class);
        }

        if (!$value instanceof Item) {
            return;
        }

        $itemId = $value->getId();
        if ($itemId === null) {
            return;
        }

        $newQuantity = $value->getQuantity();

        $qb = $this->entityManager->createQueryBuilder();
        $activeLoansCount = (int) $qb->select('COUNT(l.id)')
            ->from(Loan::class, 'l')
            ->where('l.item = :item')
            ->andWhere('l.returnedAt IS NULL')
            ->setParameter('item', $value)
            ->getQuery()
            ->getSingleScalarResult();

        if ($newQuantity < $activeLoansCount) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ active_loans }}', (string) $activeLoansCount)
                ->atPath('quantity')
                ->addViolation();
        }
    }
}
