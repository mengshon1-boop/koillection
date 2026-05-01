<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Loan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class LoanUniqueActiveLoanValidator extends ConstraintValidator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    #[\Override]
    public function validate($value, Constraint $constraint): void
    {
        if (!$constraint instanceof LoanUniqueActiveLoan) {
            throw new UnexpectedTypeException($constraint, LoanUniqueActiveLoan::class);
        }

        if (!$value instanceof Loan) {
            return;
        }

        $item = $value->getItem();
        $lentTo = $value->getLentTo();
        $lentAt = $value->getLentAt();

        if ($item === null || $lentTo === null || $lentAt === null) {
            return;
        }

        $existingLoanId = $value->getId();

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(l.id)')
            ->from(Loan::class, 'l')
            ->where('l.item = :item')
            ->andWhere('l.lentTo = :lentTo')
            ->andWhere('l.lentAt = :lentAt')
            ->andWhere('l.returnedAt IS NULL')
            ->setParameter('item', $item)
            ->setParameter('lentTo', $lentTo)
            ->setParameter('lentAt', $lentAt);

        if ($existingLoanId !== null) {
            $qb->andWhere('l.id != :existingId')
                ->setParameter('existingId', $existingLoanId);
        }

        $duplicateCount = (int) $qb->getQuery()->getSingleScalarResult();

        if ($duplicateCount > 0) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ lentTo }}', $lentTo)
                ->setParameter('{{ lentAt }}', $lentAt->format('Y-m-d'))
                ->addViolation();
        }
    }
}
