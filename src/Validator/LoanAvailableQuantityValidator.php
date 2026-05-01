<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Loan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class LoanAvailableQuantityValidator extends ConstraintValidator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    #[\Override]
    public function validate($value, Constraint $constraint): void
    {
        if (!$constraint instanceof LoanAvailableQuantity) {
            throw new UnexpectedTypeException($constraint, LoanAvailableQuantity::class);
        }

        if (!$value instanceof Loan) {
            return;
        }

        $item = $value->getItem();
        if ($item === null) {
            return;
        }

        $existingLoanId = $value->getId();

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(l.id)')
            ->from(Loan::class, 'l')
            ->where('l.item = :item')
            ->andWhere('l.returnedAt IS NULL')
            ->setParameter('item', $item);

        if ($existingLoanId !== null) {
            $qb->andWhere('l.id != :existingId')
                ->setParameter('existingId', $existingLoanId);
        }

        $activeLoansCount = (int) $qb->getQuery()->getSingleScalarResult();
        $itemQuantity = $item->getQuantity();

        if ($activeLoansCount >= $itemQuantity) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ quantity }}', (string) $itemQuantity)
                ->addViolation();
        }
    }
}
