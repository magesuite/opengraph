<?php

declare(strict_types=1);

namespace MageSuite\Opengraph\Test\Unit\Service\Processor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\File\Mime;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\TargetDirectory;
use Magento\Framework\Filesystem\Directory\Write;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\WriteFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\DataObject;
use Magento\MediaStorage\Helper\File\Storage;
use Magento\MediaStorage\Helper\File\Storage\Database;
use Magento\MediaStorage\Model\File\Uploader;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Magento\MediaStorage\Model\File\Validator\Image;
use Magento\MediaStorage\Model\File\Validator\NotProtectedExtension;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageSuite\Opengraph\Observer\BeforeCmsPageSave;
use MageSuite\Opengraph\Service\CmsImageUrlProvider;
use MageSuite\Opengraph\Service\Processor\UploadImage;
use ReflectionProperty;

class UploadImageTest extends \PHPUnit\Framework\TestCase
{
    public function testSameNameUploadsPreserveBothImages(): void
    {
        $driver = new File();
        $root = sys_get_temp_dir() . '/opengraph-' . bin2hex(random_bytes(8));
        $driver->createDirectory($root);
        $originalFiles = $_FILES;
        $instance = new ReflectionProperty(ObjectManager::class, '_instance');
        $originalObjectManager = $instance->getValue();

        try {
            $directory = new Write($this->createStub(WriteFactory::class), $driver, $root);
            $filesystem = $this->createMock(Filesystem::class);
            $filesystem->expects($this->atLeastOnce())->method('getDirectoryRead')->willReturn($directory);
            $filesystem->expects($this->atLeastOnce())->method('getDirectoryWrite')->willReturn($directory);
            $targetDirectory = $this->createMock(TargetDirectory::class);
            $targetDirectory->expects($this->atLeastOnce())->method('getDirectoryRead')->willReturn($directory);
            $targetDirectory->expects($this->atLeastOnce())->method('getDirectoryWrite')->willReturn($directory);
            $directoryList = new DirectoryList($root);
            $imageValidator = $this->createMock(Image::class);
            $imageValidator->expects($this->atLeastOnce())->method('isValid')->willReturn(true);
            $objectManager = $this->createMock(ObjectManagerInterface::class);
            $objectManager->expects($this->atLeastOnce())->method('get')->willReturnMap([
                [DirectoryList::class, $directoryList],
                [TargetDirectory::class, $targetDirectory],
                [Filesystem::class, $filesystem],
                [Mime::class, $this->createStub(Mime::class)],
                [DriverPool::class, new DriverPool()],
                [Image::class, $imageValidator]
            ]);
            ObjectManager::setInstance($objectManager);

            $storage = $this->createMock(Storage::class);
            $storage->expects($this->atLeastOnce())->method('isInternalStorage')->willReturn(true);
            $validator = $this->createMock(NotProtectedExtension::class);
            $validator->expects($this->atLeastOnce())->method('isValid')->with('png')->willReturn(true);
            $uploaderFactory = $this->createMock(UploaderFactory::class);
            $uploaderFactory->expects($this->atLeastOnce())->method('create')->with(['fileId' => 'og_image'])->willReturnCallback(
                function () use ($storage, $validator, $filesystem) {
                    return new Uploader(
                        'og_image',
                        $this->createStub(Database::class),
                        $storage,
                        $validator,
                        $filesystem
                    );
                }
            );
            $store = $this->createMock(Store::class);
            $store->expects($this->atLeastOnce())->method('getBaseUrl')->willReturn('https://example.com/media/');
            $storeManager = $this->createMock(StoreManagerInterface::class);
            $storeManager->expects($this->atLeastOnce())->method('getStore')->willReturn($store);
            $request = $this->createMock(Http::class);
            $request->expects($this->atLeastOnce())->method('getFiles')->with('og_image')->willReturn(['name' => 'same.png']);
            $request->expects($this->atLeastOnce())->method('getParams')->willReturn(['og_image' => true]);
            $processor = new UploadImage(
                $uploaderFactory,
                $directoryList,
                $filesystem,
                $storeManager,
                new CmsImageUrlProvider($storeManager),
                $request
            );
            $images = [
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgYPgPAAEDAQAIicLsAAAAAElFTkSuQmCC')
            ];
            $results = [];
            foreach ($images as $index => $image) {
                $temporaryFile = $root . '/upload-' . $index;
                file_put_contents($temporaryFile, $image);
                $_FILES['og_image'] = [
                    'name' => 'same.png',
                    'type' => 'image/png',
                    'tmp_name' => $temporaryFile,
                    'error' => UPLOAD_ERR_OK,
                    'size' => strlen($image)
                ];
                $results[] = $processor->processUpload('og_image', CmsImageUrlProvider::OPENGRAPH_CMS_IMAGE_PATH);
            }

            $this->assertNotSame($results[0]['name'], $results[1]['name']);
            $this->assertSame('same.png', $results[0]['name']);
            foreach ($results as $index => $result) {
                $this->assertSame($result['file'], $result['name']);
                $this->assertSame(
                    'https://example.com/media/opengraph/cms/' . $result['name'],
                    $result['url']
                );
                $this->assertSame($images[$index], file_get_contents($result['path'] . '/' . $result['name']));
                $page = new DataObject(['og_image' => [$result]]);
                (new BeforeCmsPageSave($request))->execute(new Observer(['object' => $page]));
                $this->assertSame($result['file'], $page->getData('og_image'));
            }
        } finally {
            $_FILES = $originalFiles;
            $instance->setValue(null, $originalObjectManager);
            $driver->deleteDirectory($root);
        }
    }

    public function testItBuildsPreviewUrlFromRelativePath(): void
    {
        $mediaPath = '/var/www/html/pub/media/';
        $relativePath = \MageSuite\Opengraph\Service\CmsImageUrlProvider::OPENGRAPH_CMS_IMAGE_PATH;

        $uploader = $this->getMockBuilder(\Magento\MediaStorage\Model\File\Uploader::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'setAllowedExtensions',
                'setAllowRenameFiles',
                'setFilesDispersion',
                'save',
                'getUploadedFileName'
            ])
            ->getMock();
        $uploader->method('save')->with($mediaPath . $relativePath)->willReturn([
            'tmp_name' => '/tmp/phpabc',
            'path' => $mediaPath . $relativePath,
            'file' => 'image.jpg'
        ]);
        $uploader->method('getUploadedFileName')->willReturn('image.jpg');

        $uploaderFactory = $this->createMock(\Magento\MediaStorage\Model\File\UploaderFactory::class);
        $uploaderFactory->method('create')->willReturn($uploader);

        $mediaDirectory = $this->createMock(\Magento\Framework\Filesystem\Directory\ReadInterface::class);
        $mediaDirectory->method('getAbsolutePath')->with($relativePath)->willReturn($mediaPath . $relativePath);
        $filesystem = $this->createMock(\Magento\Framework\Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($mediaDirectory);

        $store = $this->createMock(\Magento\Store\Model\Store::class);
        $store->method('getBaseUrl')->willReturn('https://example.com/media/');
        $storeManager = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getFiles')->with('og_image')->willReturn(['name' => 'image.jpg']);

        $processor = new \MageSuite\Opengraph\Service\Processor\UploadImage(
            $uploaderFactory,
            $this->createMock(\Magento\Framework\App\Filesystem\DirectoryList::class),
            $filesystem,
            $storeManager,
            new \MageSuite\Opengraph\Service\CmsImageUrlProvider($storeManager),
            $request
        );

        $result = $processor->processUpload('og_image', $relativePath);

        $this->assertSame('https://example.com/media/opengraph/cms/image.jpg', $result['url']);
    }
}
