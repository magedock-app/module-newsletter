<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use MageDock\Newsletter\Api\SubscriberManagementInterface;
use Magento\Newsletter\Model\ResourceModel\Subscriber\Grid\CollectionFactory;
use Magento\Newsletter\Model\SubscriberFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Same steps as Magento_Newsletter's Subscriber grid, MassUnsubscribe and MassDelete.
 */
class SubscriberManagement implements SubscriberManagementInterface
{
    private const RESOURCE = 'Magento_Newsletter::subscriber';
    public const STATUSES = ['1' => 'Subscribed', '2' => 'Not Activated', '3' => 'Unsubscribed', '4' => 'Unconfirmed'];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly SubscriberFactory $subscriberFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly GridBuilder $gridBuilder,
        private readonly Guard $guard
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getList(
        int $page = 1,
        int $pageSize = 20,
        string $sort = '',
        string $dir = '',
        string $search = '',
        string $filters = ''
    ): ResultInterface {
        $this->guard->require(self::RESOURCE);
        $query = GridQuery::fromParams($page, $pageSize, $sort ?: 'subscriber_id', $sort ? $dir : 'desc', $search, $filters);
        $websites = $groups = $stores = [];
        foreach ($this->storeManager->getWebsites() as $website) {
            $websites[(string) $website->getId()] = $website->getName();
        }
        foreach ($this->storeManager->getGroups() as $group) {
            $groups[(string) $group->getId()] = $group->getName();
        }
        foreach ($this->storeManager->getStores() as $store) {
            $stores[(string) $store->getId()] = $store->getName();
        }
        $single = $this->storeManager->isSingleStoreMode();
        $columns = [
            'subscriber_id' => ['label' => 'ID', 'type' => 'number', 'field' => 'main_table.subscriber_id'],
            'email' => ['label' => 'Email', 'type' => 'text', 'field' => 'main_table.subscriber_email', 'search' => true],
            'type' => ['label' => 'Type', 'type' => 'options', 'field' => 'type', 'options' => ['1' => 'Guest', '2' => 'Customer']],
            'firstname' => ['label' => 'Customer First Name', 'type' => 'text', 'field' => 'customer.firstname', 'search' => true],
            'lastname' => ['label' => 'Customer Last Name', 'type' => 'text', 'field' => 'customer.lastname', 'search' => true],
            'status' => ['label' => 'Status', 'type' => 'options', 'field' => 'main_table.subscriber_status', 'options' => self::STATUSES],
            'website' => ['label' => 'Web Site', 'type' => 'options', 'field' => 'store.website_id', 'options' => $websites, 'hidden' => $single],
            'group' => ['label' => 'Store', 'type' => 'options', 'field' => 'store.group_id', 'options' => $groups, 'hidden' => $single],
            'store' => ['label' => 'Store View', 'type' => 'options', 'field' => 'main_table.store_id', 'options' => $stores, 'hidden' => $single],
            'customer_id' => ['label' => 'Customer ID', 'type' => 'number', 'field' => false, 'hidden' => true],
        ];
        return new Result($this->gridBuilder->fromCollection(
            $this->collectionFactory->create(),
            $columns,
            $query,
            static fn ($item) => [
                'subscriber_id' => (int) $item->getSubscriberId(),
                'email' => $item->getSubscriberEmail(),
                'type' => (string) $item->getType(),
                'firstname' => $item->getFirstname(),
                'lastname' => $item->getLastname(),
                'status' => (string) $item->getSubscriberStatus(),
                'website' => (string) $item->getWebsiteId(),
                'group' => (string) $item->getGroupId(),
                'store' => (string) $item->getStoreId(),
                'customer_id' => (int) $item->getCustomerId() ?: null,
            ],
            'subscriber_id'
        ));
    }

    /**
     * @inheritdoc
     */
    public function unsubscribe(array $ids): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $ids = $this->guard->ids($ids, 'Please select one or more subscribers.');
        foreach ($ids as $id) {
            $subscriber = $this->subscriberFactory->create()->load($id);
            if ($subscriber->getId()) {
                $subscriber->unsubscribe();
            }
        }
        return new Result(['message' => (string) __('A total of %1 record(s) were updated.', count($ids)), 'count' => count($ids)]);
    }

    /**
     * @inheritdoc
     */
    public function delete(array $ids): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $ids = $this->guard->ids($ids, 'Please select one or more subscribers.');
        foreach ($ids as $id) {
            $subscriber = $this->subscriberFactory->create()->load($id);
            if ($subscriber->getId()) {
                $subscriber->delete();
            }
        }
        return new Result(['message' => (string) __('Total of %1 record(s) were deleted.', count($ids)), 'count' => count($ids)]);
    }
}
