<?php

declare(strict_types=1);

namespace App\Service;

use App\Attribute\Upload;
use App\Enum\ConfigurationEnum;
use App\Repository\ConfigurationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessor;

class ImageHandler
{
    private readonly PropertyAccessor $accessor;
    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly RandomStringGenerator $randomStringGenerator,
        private readonly ThumbnailGenerator $thumbnailGenerator,
        private readonly Security $security,
        private readonly ConfigurationRepository $configurationRepository,
        #[Autowire('%kernel.project_dir%/public')] private readonly string $publicPath,
        #[Autowire(param: 'kernel.environment')] private readonly string $env
    ) {
        $this->accessor = PropertyAccess::createPropertyAccessor();
        $this->filesystem = new Filesystem();
    }

    public function upload(object $entity, string $property, Upload $attribute): void
    {
        $file = $this->accessor->getValue($entity, $property);

        if ($file instanceof UploadedFile) {
            $user = $this->security->getUser();

            if ($this->env === 'test') {
                $relativePath = '/tmp/';
                $absolutePath = '/tmp/';
            } else {
                $relativePath = 'uploads/' . $user->getId() . '/';
                $absolutePath = $this->publicPath . '/' . $relativePath;
            }

            $generatedName = $this->randomStringGenerator->generate(20);
            $extension = $file->guessExtension()  ?? 'png';
            $fileName = $generatedName . '.' . $extension;
            $file->move($absolutePath, $fileName);

            $oldPaths = $this->getAllOldPaths($entity, $attribute);
            
            $this->accessor->setValue($entity, $attribute->getPathProperty(), $relativePath . $fileName);

            if ($attribute->getMaxWidth() || $attribute->getMaxHeight()) {
                $this->thumbnailGenerator->crop($absolutePath . '/' . $fileName, $attribute->getMaxWidth(), $attribute->getMaxHeight());
            }

            $thumbnailFormat = $this->configurationRepository->findOneBy(['label' => ConfigurationEnum::THUMBNAILS_FORMAT])?->getValue() ?? $extension;
            $smallThumbnailFileName = null;
            if (null !== $attribute->getSmallThumbnailPathProperty()) {
                $smallThumbnailFileName = $generatedName . '_small.' . $thumbnailFormat;
                $result = $this->thumbnailGenerator->generate($absolutePath . '/' . $fileName, $absolutePath . '/' . $smallThumbnailFileName, 300, $thumbnailFormat);
                $this->accessor->setValue($entity, $attribute->getSmallThumbnailPathProperty(), $result ? $relativePath . $smallThumbnailFileName : null);
            }

            $largeThumbnailFileName = null;
            if (null !== $attribute->getLargeThumbnailPathProperty()) {
                $largeThumbnailFileName = $generatedName . '_large.' . $thumbnailFormat;
                $result = $this->thumbnailGenerator->generate($absolutePath . '/' . $fileName, $absolutePath . '/' . $largeThumbnailFileName, 600, $thumbnailFormat);
                $this->accessor->setValue($entity, $attribute->getLargeThumbnailPathProperty(), $result ? $relativePath . $largeThumbnailFileName : null);
            }

            if (null !== $attribute->getOriginalFilenamePathProperty()) {
                $this->accessor->setValue($entity, $attribute->getOriginalFilenamePathProperty(), $file->getClientOriginalName());
            }

            $this->accessor->setValue($entity, $property, null);

            foreach ($oldPaths as $oldPath) {
                if ($oldPath) {
                    $this->safeDelete($oldPath);
                }
            }
        }
    }

    public function prepareUploadWithBackup(object $entity, string $property, Upload $attribute): array
    {
        $file = $this->accessor->getValue($entity, $property);
        $operation = [
            'success' => false,
            'entity' => $entity,
            'property' => $property,
            'attribute' => $attribute,
            'backupPaths' => [],
            'newPaths' => [],
            'originalFile' => null,
        ];

        if ($file instanceof UploadedFile) {
            $user = $this->security->getUser();

            if ($this->env === 'test') {
                $relativePath = '/tmp/';
                $absolutePath = '/tmp/';
            } else {
                $relativePath = 'uploads/' . $user->getId() . '/';
                $absolutePath = $this->publicPath . '/' . $relativePath;
            }

            $oldPaths = $this->getAllOldPaths($entity, $attribute);
            $backupPaths = [];

            foreach ($oldPaths as $oldPath) {
                if ($oldPath) {
                    $absoluteOldPath = $this->getAbsolutePath($oldPath);
                    if ($this->filesystem->exists($absoluteOldPath)) {
                        $backupPath = $absoluteOldPath . '.backup.' . uniqid();
                        $this->filesystem->rename($absoluteOldPath, $backupPath);
                        $backupPaths[$oldPath] = $backupPath;
                    }
                }
            }

            $generatedName = $this->randomStringGenerator->generate(20);
            $extension = $file->guessExtension()  ?? 'png';
            $fileName = $generatedName . '.' . $extension;
            $file->move($absolutePath, $fileName);

            $newPaths = [];
            $newMainPath = $relativePath . $fileName;
            $newPaths['main'] = $newMainPath;

            if ($attribute->getMaxWidth() || $attribute->getMaxHeight()) {
                $this->thumbnailGenerator->crop($absolutePath . '/' . $fileName, $attribute->getMaxWidth(), $attribute->getMaxHeight());
            }

            $thumbnailFormat = $this->configurationRepository->findOneBy(['label' => ConfigurationEnum::THUMBNAILS_FORMAT])?->getValue() ?? $extension;
            
            if (null !== $attribute->getSmallThumbnailPathProperty()) {
                $smallThumbnailFileName = $generatedName . '_small.' . $thumbnailFormat;
                $result = $this->thumbnailGenerator->generate($absolutePath . '/' . $fileName, $absolutePath . '/' . $smallThumbnailFileName, 300, $thumbnailFormat);
                if ($result) {
                    $newPaths['small'] = $relativePath . $smallThumbnailFileName;
                }
            }

            if (null !== $attribute->getLargeThumbnailPathProperty()) {
                $largeThumbnailFileName = $generatedName . '_large.' . $thumbnailFormat;
                $result = $this->thumbnailGenerator->generate($absolutePath . '/' . $fileName, $absolutePath . '/' . $largeThumbnailFileName, 600, $thumbnailFormat);
                if ($result) {
                    $newPaths['large'] = $relativePath . $largeThumbnailFileName;
                }
            }

            if (null !== $attribute->getOriginalFilenamePathProperty()) {
                $newPaths['originalFilename'] = $file->getClientOriginalName();
            }

            $this->accessor->setValue($entity, $attribute->getPathProperty(), $newMainPath);
            if (isset($newPaths['small']) && $attribute->getSmallThumbnailPathProperty()) {
                $this->accessor->setValue($entity, $attribute->getSmallThumbnailPathProperty(), $newPaths['small']);
            }
            if (isset($newPaths['large']) && $attribute->getLargeThumbnailPathProperty()) {
                $this->accessor->setValue($entity, $attribute->getLargeThumbnailPathProperty(), $newPaths['large']);
            }
            if (isset($newPaths['originalFilename']) && $attribute->getOriginalFilenamePathProperty()) {
                $this->accessor->setValue($entity, $attribute->getOriginalFilenamePathProperty(), $newPaths['originalFilename']);
            }
            $this->accessor->setValue($entity, $property, null);

            $operation = [
                'success' => true,
                'entity' => $entity,
                'property' => $property,
                'attribute' => $attribute,
                'backupPaths' => $backupPaths,
                'newPaths' => $newPaths,
                'originalFile' => $file,
            ];
        }

        return $operation;
    }

    public function commitUpload(array $operation): void
    {
        if (!$operation['success']) {
            return;
        }

        foreach ($operation['backupPaths'] as $originalPath => $backupPath) {
            if ($this->filesystem->exists($backupPath)) {
                $this->filesystem->remove($backupPath);
            }
        }
    }

    public function rollbackUpload(array $operation): void
    {
        if (!$operation['success']) {
            return;
        }

        foreach ($operation['newPaths'] as $key => $newPath) {
            if ($key !== 'originalFilename' && $newPath) {
                $this->safeDelete($newPath);
            }
        }

        foreach ($operation['backupPaths'] as $originalPath => $backupPath) {
            if ($this->filesystem->exists($backupPath)) {
                $absoluteOriginalPath = $this->getAbsolutePath($originalPath);
                $this->filesystem->rename($backupPath, $absoluteOriginalPath);
            }
        }
    }

    public function prepareRemoveOldFileWithBackup(object $entity, Upload $attribute): array
    {
        $oldPaths = $this->getAllOldPaths($entity, $attribute);
        $backupPaths = [];

        foreach ($oldPaths as $oldPath) {
            if ($oldPath) {
                $absoluteOldPath = $this->getAbsolutePath($oldPath);
                if ($this->filesystem->exists($absoluteOldPath)) {
                    $backupPath = $absoluteOldPath . '.backup.' . uniqid();
                    $this->filesystem->rename($absoluteOldPath, $backupPath);
                    $backupPaths[$oldPath] = $backupPath;
                }
            }
        }

        return $backupPaths;
    }

    public function commitRemoveOldFile(array $backupPaths): void
    {
        foreach ($backupPaths as $originalPath => $backupPath) {
            if ($this->filesystem->exists($backupPath)) {
                $this->filesystem->remove($backupPath);
            }
        }
    }

    public function rollbackRemoveOldFile(array $backupPaths): void
    {
        foreach ($backupPaths as $originalPath => $backupPath) {
            if ($this->filesystem->exists($backupPath)) {
                $absoluteOriginalPath = $this->getAbsolutePath($originalPath);
                $this->filesystem->rename($backupPath, $absoluteOriginalPath);
            }
        }
    }

    public function setFileFromFilename(object $entity, string $property, Upload $attribute): void
    {
        $path = $this->accessor->getValue($entity, $attribute->getPathProperty());

        if (null !== $path) {
            $file = new File($this->publicPath . '/' . $path, false);
            $this->accessor->setValue($entity, $property, $file);
        }
    }

    public function removeOldFile(object $entity, Upload $attribute): void
    {
        $paths = $this->getAllOldPaths($entity, $attribute);
        foreach ($paths as $path) {
            if ($path) {
                $this->safeDelete($path);
            }
        }
    }

    private function getAllOldPaths(object $entity, Upload $attribute): array
    {
        $paths = [];

        if (null !== $attribute->getPathProperty()) {
            $paths[] = $this->accessor->getValue($entity, $attribute->getPathProperty());
        }

        if (null !== $attribute->getSmallThumbnailPathProperty()) {
            $paths[] = $this->accessor->getValue($entity, $attribute->getSmallThumbnailPathProperty());
        }

        if (null !== $attribute->getLargeThumbnailPathProperty()) {
            $paths[] = $this->accessor->getValue($entity, $attribute->getLargeThumbnailPathProperty());
        }

        return array_filter($paths);
    }

    private function getAbsolutePath(string $path): string
    {
        return str_starts_with($path, '/tmp') ? $path : $this->publicPath . '/' . $path;
    }

    private function safeDelete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $absolutePath = $this->getAbsolutePath($path);
        
        if ($this->filesystem->exists($absolutePath)) {
            $this->filesystem->remove($absolutePath);
        }
    }
}
