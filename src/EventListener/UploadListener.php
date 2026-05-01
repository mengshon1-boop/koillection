<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Attribute\UploadAnnotationReader;
use App\Service\ImageHandler;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessor;

#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postLoad)]
#[AsDoctrineListener(event: Events::postFlush)]
class UploadListener implements EventSubscriberInterface
{
    private PropertyAccessor $accessor;
    private array $pendingOperations = [];
    private array $pendingRemovals = [];

    public function __construct(
        private readonly UploadAnnotationReader $reader,
        private readonly ImageHandler $handler,
        #[Autowire(param: 'kernel.environment')] private readonly string $env
    ) {
        $this->accessor = PropertyAccess::createPropertyAccessor();
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => 'onKernelException',
            KernelEvents::TERMINATE => 'onKernelTerminate',
        ];
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        $oid = spl_object_id($entity);

        foreach ($this->reader->getUploadFields($entity) as $property => $attribute) {
            $operation = $this->handler->prepareUploadWithBackup($entity, $property, $attribute);
            if ($operation['success']) {
                $this->pendingOperations[$oid][] = $operation;
            }
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $oid = spl_object_id($entity);
            
            foreach ($this->reader->getUploadFields($entity) as $property => $attribute) {
                $operation = $this->handler->prepareUploadWithBackup($entity, $property, $attribute);
                if ($operation['success']) {
                    $this->pendingOperations[$oid][] = $operation;
                }

                if (null !== $attribute->getDeleteProperty() && true === $this->accessor->getValue($entity, $attribute->getDeleteProperty())) {
                    $backupPaths = $this->handler->prepareRemoveOldFileWithBackup($entity, $attribute);
                    if (!empty($backupPaths)) {
                        $this->pendingRemovals[$oid][] = $backupPaths;
                    }
                }

                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($entity::class), $entity);
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $oid = spl_object_id($entity);
            
            foreach ($this->reader->getUploadFields($entity) as $attribute) {
                $backupPaths = $this->handler->prepareRemoveOldFileWithBackup($entity, $attribute);
                if (!empty($backupPaths)) {
                    $this->pendingRemovals[$oid][] = $backupPaths;
                }
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        foreach ($this->pendingOperations as $operations) {
            foreach ($operations as $operation) {
                $this->handler->commitUpload($operation);
            }
        }

        foreach ($this->pendingRemovals as $removals) {
            foreach ($removals as $backupPaths) {
                $this->handler->commitRemoveOldFile($backupPaths);
            }
        }

        $this->clearPendingOperations();
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $entity = $args->getObject();

        foreach ($this->reader->getUploadFields($entity) as $property => $attribute) {
            $this->handler->setFileFromFilename($entity, $property, $attribute);
        }
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $entity = $args->getObject();

        foreach ($this->reader->getUploadFields($entity) as $attribute) {
            $this->handler->removeOldFile($entity, $attribute);
        }
    }

    public function onKernelException(): void
    {
        $this->rollbackAllPendingOperations();
    }

    public function onKernelTerminate(): void
    {
        $this->clearPendingOperations();
    }

    private function rollbackAllPendingOperations(): void
    {
        foreach ($this->pendingOperations as $operations) {
            foreach ($operations as $operation) {
                $this->handler->rollbackUpload($operation);
            }
        }

        foreach ($this->pendingRemovals as $removals) {
            foreach ($removals as $backupPaths) {
                $this->handler->rollbackRemoveOldFile($backupPaths);
            }
        }

        $this->clearPendingOperations();
    }

    private function clearPendingOperations(): void
    {
        $this->pendingOperations = [];
        $this->pendingRemovals = [];
    }

    public function hasPendingOperations(): bool
    {
        return !empty($this->pendingOperations) || !empty($this->pendingRemovals);
    }
}
