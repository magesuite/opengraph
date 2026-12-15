<?php

declare(strict_types=1);

namespace MageSuite\Opengraph\Service\Processor;

class UploadImage
{
    public function __construct(
        protected \Magento\MediaStorage\Model\File\UploaderFactory $uploaderFactory,
        protected \Magento\Framework\App\Filesystem\DirectoryList $directoryList,
        protected \Magento\Framework\Filesystem $filesystem,
        protected \Magento\Store\Model\StoreManagerInterface $storeManager,
        protected \MageSuite\Opengraph\Service\CmsImageUrlProvider $cmsImageUrlProvider,
        protected \Magento\Framework\App\RequestInterface $request
    ) {
    }

    public function processUpload(string $imageName, string $path): array
    {
        $file = $this->request->getFiles($imageName);

        if (!isset($file['name'])) {
            return ['error' => __('Image file has been not uploaded'), 'errorcode' => __('Image file has been not uploaded')];
        }

        $uploader = $this->uploaderFactory->create(['fileId' => $imageName]);
        $uploader->setAllowedExtensions(['jpg', 'jpeg', 'gif', 'png', 'svg']);
        $uploader->setAllowRenameFiles(false);
        $uploader->setFilesDispersion(false);

        $absolutePath = $this->filesystem->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA)->getAbsolutePath($path);
        $result = $uploader->save($absolutePath);

        if (!$result) {
            throw new \Magento\Framework\Exception\LocalizedException(__('File can not be saved to the destination folder.'));
        }

        $result['tmp_name'] = str_replace('\\', '/', $result['tmp_name']);
        $result['path'] = str_replace('\\', '/', $result['path']);
        $result['url'] = $this->cmsImageUrlProvider->getImageUrl($uploader->getUploadedFileName(), $path);
        $result['name'] = $result['file'];

        return $result;
    }
}
