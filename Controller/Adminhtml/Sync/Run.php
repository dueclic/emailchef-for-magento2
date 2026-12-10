<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Controller\Adminhtml\Sync;

use Dueclic\Emailchef\Model\Api;
use Dueclic\Emailchef\Model\Sync;
use Magento\Backend\App\Action;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Run extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Dueclic_Emailchef::manage';

    public function __construct(
        Action\Context $context,
        private Api $api,
        private Sync $sync,
        private StoreManagerInterface $stores,
        private Session $session,
        private WriterInterface $writer,
        private TypeListInterface $cache
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $website = (int)$this->getRequest()->getParam('website');
        $action = $this->getRequest()->getParam('operation');
        $panel = match ($action) {
            'create', 'select' => 'list',
            'prepare', 'start' => 'import',
            default => 'connection',
        };
        try {
            if ($website < 1 || !$this->stores->getWebsite($website)->getId()) {
                throw new LocalizedException(__('Select a website.'));
            }
            switch ($action) {
                case 'lists':
                    $this->session->unsetData('emailchef_lists_' . $website);
                    $confirm = $this->api->requiresConfirmation($website);
                    $lists = $this->api->lists($website);
                    $panel = 'list';
                    $this->messageManager->addSuccessMessage($confirm ? __('Connected. Double opt-in required.') : __('Connected. Single opt-in available.'));
                    if (!$lists) {
                        $this->messageManager->addNoticeMessage(__('This account has no mailing lists.'));
                    }
                    $this->session->setData('emailchef_lists_' . $website, $lists);
                    break;
                case 'select':
                    $id = (int)$this->getRequest()->getParam('list_id');
                    if (!array_key_exists($id, $this->api->lists($website))) {
                        throw new LocalizedException(__('Select an available mailing list.'));
                    }
                    $this->writer->save('emailchef/general/list_id', $id, 'websites', $website);
                    $this->cache->cleanType('config');
                    $panel = 'import';
                    $this->messageManager->addSuccessMessage(__('Selected mailing list %1 for this website.', $id));
                    break;
                case 'create':
                    $name = trim((string)$this->getRequest()->getParam('list_name'));
                    if ($name === '' || mb_strlen($name) > 100) {
                        throw new LocalizedException(__('Enter a list name of up to 100 characters.'));
                    }
                    $id = $this->api->createList($website, $name, $this->sync->websiteUrl($website));
                    $lists = (array)$this->session->getData('emailchef_lists_' . $website);
                    $lists[$id] = $name;
                    $this->session->setData('emailchef_lists_' . $website, $lists);
                    $this->messageManager->addSuccessMessage(__('Created mailing list %1.', $id));
                    break;
                case 'prepare':
                case 'start':
                    $this->sync->action($website, $action);
                    $this->messageManager->addSuccessMessage($action === 'start' ? __('Initial import scheduled.') : __('Mailing list fields are ready.'));
                    break;
                default:
                    throw new LocalizedException(__('Unknown Emailchef operation.'));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index', ['website' => $website, 'panel' => $panel]);
    }
}
