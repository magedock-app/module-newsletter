<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use MageDock\Newsletter\Api\ProblemManagementInterface;
use Magento\Newsletter\Model\ResourceModel\Grid\CollectionFactory as GridCollectionFactory;
use Magento\Newsletter\Model\ResourceModel\Problem\CollectionFactory;

/**
 * Same steps as Magento_Newsletter's Problem grid with its Unsubscribe Selected / Delete Selected Problems buttons.
 */
class ProblemManagement implements ProblemManagementInterface
{
    private const RESOURCE = 'Magento_Newsletter::problem';

    public function __construct(
        private readonly GridCollectionFactory $gridCollectionFactory,
        private readonly CollectionFactory $collectionFactory,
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
        $query = GridQuery::fromParams($page, $pageSize, $sort ?: 'problem_id', $sort ? $dir : 'desc', $search, $filters);
        $columns = [
            'problem_id' => ['label' => 'ID', 'type' => 'number', 'field' => 'main_table.problem_id'],
            'subscriber' => ['label' => 'Subscriber', 'type' => 'text', 'field' => 'subscriber.subscriber_email', 'search' => true],
            'queue_start' => ['label' => 'Queue Start Date', 'type' => 'datetime', 'field' => 'queue.queue_start_at'],
            'queue' => ['label' => 'Queue Subject', 'type' => 'text', 'field' => 'template.template_subject', 'search' => true],
            'problem_code' => ['label' => 'Error Code', 'type' => 'number', 'field' => 'main_table.problem_error_code'],
            'problem_text' => ['label' => 'Error Text', 'type' => 'text', 'field' => 'main_table.problem_error_text', 'search' => true],
        ];
        return new Result($this->gridBuilder->fromCollection(
            $this->gridCollectionFactory->create(),
            $columns,
            $query,
            static function ($item) {
                $name = trim($item->getCustomerFirstName() . ' ' . $item->getCustomerLastName());
                return [
                    'problem_id' => (int) $item->getProblemId(),
                    'subscriber' => $name !== '' ? sprintf('%s (%s)', $name, $item->getSubscriberEmail()) : $item->getSubscriberEmail(),
                    'queue_start' => $item->getQueueStartAt(),
                    'queue' => $item->getTemplateSubject(),
                    'problem_code' => (int) $item->getProblemErrorCode(),
                    'problem_text' => $item->getProblemErrorText(),
                ];
            },
            'problem_id'
        ));
    }

    /**
     * @inheritdoc
     */
    public function unsubscribe(array $ids): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $ids = $this->guard->ids($ids, 'Please select one or more problems.');
        $collection = $this->collectionFactory->create();
        $collection->addSubscriberInfo()->addFieldToFilter('main_table.problem_id', ['in' => $ids])->load();
        $collection->walk('unsubscribe');
        return new Result(['message' => (string) __('We unsubscribed the people you identified.'), 'count' => $collection->count()]);
    }

    /**
     * @inheritdoc
     */
    public function delete(array $ids): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $ids = $this->guard->ids($ids, 'Please select one or more problems.');
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('main_table.problem_id', ['in' => $ids])->load();
        $count = $collection->count();
        $collection->walk('delete');
        return new Result(['message' => (string) __('The problems you identified have been deleted.'), 'count' => $count]);
    }
}
