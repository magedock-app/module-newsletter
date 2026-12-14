<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use MageDock\Newsletter\Api\QueueManagementInterface;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Newsletter\Model\Queue;
use Magento\Newsletter\Model\QueueFactory;
use Magento\Newsletter\Model\ResourceModel\Queue\Grid\CollectionFactory;
use Magento\Newsletter\Model\TemplateFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Same steps as Magento_Newsletter's Queue grid, Edit, Save, Start, Pause, Resume and Cancel.
 *
 * Dates go in and out as "Y-m-d H:i:s" in the store's time zone (general/locale/timezone), like the admin shows them.
 */
class QueueManagement implements QueueManagementInterface
{
    private const RESOURCE = 'Magento_Newsletter::queue';
    public const STATUSES = [
        Queue::STATUS_NEVER => 'Not Sent', Queue::STATUS_SENDING => 'Sending', Queue::STATUS_CANCEL => 'Cancelled',
        Queue::STATUS_SENT => 'Sent', Queue::STATUS_PAUSE => 'Paused',
    ];
    /** action => [allowed from statuses, new status] */
    private const ACTIONS = [
        'start' => [[Queue::STATUS_NEVER, Queue::STATUS_PAUSE], Queue::STATUS_SENDING],
        'pause' => [[Queue::STATUS_SENDING], Queue::STATUS_PAUSE],
        'resume' => [[Queue::STATUS_PAUSE], Queue::STATUS_SENDING],
        'cancel' => [[Queue::STATUS_SENDING], Queue::STATUS_CANCEL],
    ];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly QueueFactory $queueFactory,
        private readonly TemplateFactory $templateFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly TimezoneInterface $timezone,
        private readonly DateTime $dateTime,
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
        $query = GridQuery::fromParams($page, $pageSize, $sort ?: 'queue_id', $sort ? $dir : 'desc', $search, $filters);
        $columns = [
            'queue_id' => ['label' => 'ID', 'type' => 'number', 'field' => 'main_table.queue_id'],
            'start_at' => ['label' => 'Queue Start', 'type' => 'datetime', 'field' => 'main_table.queue_start_at'],
            'finish_at' => ['label' => 'Queue End', 'type' => 'datetime', 'field' => 'main_table.queue_finish_at'],
            'newsletter_subject' => ['label' => 'Subject', 'type' => 'text', 'field' => 'main_table.newsletter_subject', 'search' => true],
            'status' => ['label' => 'Status', 'type' => 'options', 'field' => 'main_table.queue_status', 'options' => self::STATUSES],
            'subscribers_sent' => ['label' => 'Processed', 'type' => 'number'],
            'subscribers_total' => ['label' => 'Recipients', 'type' => 'number'],
        ];
        return new Result($this->gridBuilder->fromCollection(
            $this->collectionFactory->create(),
            $columns,
            $query,
            fn ($item) => [
                'queue_id' => (int) $item->getQueueId(),
                'start_at' => $item->getQueueStartAt(),
                'finish_at' => $item->getQueueFinishAt(),
                'newsletter_subject' => $item->getNewsletterSubject(),
                'status' => (string) $item->getQueueStatus(),
                'subscribers_sent' => (int) $item->getSubscribersSent(),
                'subscribers_total' => (int) $item->getSubscribersTotal(),
            ],
            'queue_id'
        ));
    }

    /**
     * @inheritdoc
     */
    public function get(int $queueId, int $templateId = 0): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        [$queue, $template] = $this->prepare($queueId, $templateId);
        $status = (int) $queue->getQueueStatus();
        $isNew = !$queue->getId();
        $editable = in_array($status, [Queue::STATUS_NEVER, Queue::STATUS_PAUSE], true);
        $isText = (int) $template->getTemplateType() === TemplateTypesInterface::TYPE_TEXT;

        $stores = [];
        foreach ($this->storeManager->getStores() as $store) {
            $stores[] = ['value' => (string) $store->getId(), 'label' => $store->getName()];
        }
        $fields = [
            // Local time of the store's time zone, like the admin form; grid dates are UTC.
            ['id' => 'start_at', 'label' => 'Queue Date Start', 'type' => 'datetime', 'value' => $this->toLocal($queue->getQueueStartAt()),
                'timezone' => $this->timezone->getConfigTimezone(), 'readonly' => $status !== Queue::STATUS_NEVER],
        ];
        if (!$this->storeManager->isSingleStoreMode()) {
            $fields[] = ['id' => 'stores', 'label' => 'Subscribers From', 'type' => 'multiselect', 'options' => $stores,
                'value' => array_map('strval', $isNew ? [] : (array) $queue->getStores()), 'required' => true,
                'readonly' => $status !== Queue::STATUS_NEVER];
        }
        $value = static fn ($own, $fallback) => $isNew ? $fallback : $own;
        $fields[] = ['id' => 'subject', 'label' => 'Subject', 'type' => 'text', 'required' => true, 'readonly' => !$editable,
            'value' => $value($queue->getNewsletterSubject(), $template->getTemplateSubject())];
        $fields[] = ['id' => 'sender_name', 'label' => 'Sender Name', 'type' => 'text', 'required' => true, 'readonly' => !$editable,
            'value' => $value($queue->getNewsletterSenderName(), $template->getTemplateSenderName())];
        $fields[] = ['id' => 'sender_email', 'label' => 'Sender Email', 'type' => 'email', 'required' => true, 'readonly' => !$editable,
            'value' => $value($queue->getNewsletterSenderEmail(), $template->getTemplateSenderEmail())];
        $fields[] = ['id' => 'text', 'label' => 'Message', 'type' => $isText ? 'textarea' : 'html', 'required' => true,
            'readonly' => $status !== Queue::STATUS_NEVER, 'value' => $value($queue->getNewsletterText(), $template->getTemplateText())];
        if (!$isText) {
            $fields[] = ['id' => 'styles', 'label' => 'Newsletter Styles', 'type' => 'textarea', 'readonly' => $status !== Queue::STATUS_NEVER,
                'value' => $value($queue->getNewsletterStyles(), $template->getTemplateStyles())];
        }

        return new Result([
            'id' => $queue->getId() ? (int) $queue->getId() : null,
            'template_id' => (int) $template->getId(),
            'label' => 'Edit Queue',
            'status' => (string) $status,
            'status_label' => self::STATUSES[$status] ?? null,
            'can_save' => $editable,
            'can_resume' => $status === Queue::STATUS_PAUSE,
            'actions' => $isNew ? [] : $this->available($status),
            'groups' => [['id' => 'base_fieldset', 'label' => 'Queue Information', 'groups' => [], 'fields' => $fields]],
        ]);
    }

    /**
     * @inheritdoc
     */
    public function save(int $queueId, $values, int $templateId = 0): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $values = $this->guard->values($values);
        [$queue, $template] = $this->prepare($queueId, $templateId);
        $status = (int) $queue->getQueueStatus();
        if (!in_array($status, [Queue::STATUS_NEVER, Queue::STATUS_PAUSE], true)) {
            throw new LocalizedException(__('A newsletter that is %1 can\'t be changed.', strtolower(self::STATUSES[$status] ?? '')));
        }
        $isNew = !$queue->getId();
        $pick = static fn (string $key, $current, $fallback) => array_key_exists($key, $values) ? $values[$key] : ($isNew ? $fallback : $current);

        $subject = trim((string) $pick('subject', $queue->getNewsletterSubject(), $template->getTemplateSubject()));
        $senderName = trim((string) $pick('sender_name', $queue->getNewsletterSenderName(), $template->getTemplateSenderName()));
        $senderEmail = trim((string) $pick('sender_email', $queue->getNewsletterSenderEmail(), $template->getTemplateSenderEmail()));
        $text = (string) $pick('text', $queue->getNewsletterText(), $template->getTemplateText());
        foreach (['Subject' => $subject, 'Sender Name' => $senderName, 'Sender Email' => $senderEmail, 'Message' => $text] as $label => $v) {
            if (trim($v) === '') {
                throw new InputException(__('"%1" is required. Enter and try again.', $label));
            }
        }
        if (!(new EmailAddress())->isValid($senderEmail)) {
            throw new InputException(__('"%1" isn\'t a valid email address.', $senderEmail));
        }

        if ($status === Queue::STATUS_NEVER) {
            if (array_key_exists('start_at', $values)) {
                $queue->setQueueStartAt($this->toUtc((string) $values['start_at']));
            }
            if ($this->storeManager->isSingleStoreMode()) {
                $stores = [(int) $this->storeManager->getDefaultStoreView()->getId()];
            } else {
                $stores = array_map('intval', (array) $pick('stores', $queue->getStores(), []));
                if (!$stores) {
                    throw new InputException(__('"%1" is required. Enter and try again.', 'Subscribers From'));
                }
            }
            $queue->setStores($stores);
            $queue->setNewsletterText($text)
                ->setNewsletterStyles((string) $pick('styles', $queue->getNewsletterStyles(), $template->getTemplateStyles()));
        }
        $queue->setNewsletterSubject($subject)->setNewsletterSenderName($senderName)->setNewsletterSenderEmail($senderEmail);
        if ($isNew) {
            $queue->setNewsletterType($template->getTemplateType());
        }
        if ($status === Queue::STATUS_PAUSE && !empty($values['resume'])) {
            $queue->setQueueStatus(Queue::STATUS_SENDING);
        }
        $queue->save();
        return new Result(['message' => (string) __('You saved the newsletter queue.'), 'id' => (int) $queue->getId()]);
    }

    /**
     * @inheritdoc
     */
    public function runAction(int $queueId, string $action): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        if (!isset(self::ACTIONS[$action])) {
            throw new InputException(__('Action must be start, pause, resume or cancel.'));
        }
        $queue = $this->load($queueId);
        [$from, $to] = self::ACTIONS[$action];
        $status = (int) $queue->getQueueStatus();
        if (!in_array($status, $from, true)) {
            throw new LocalizedException(__('A newsletter that is %1 can\'t be %2.', strtolower(self::STATUSES[$status] ?? ''), $action === 'start' ? 'started' : $action . 'd'));
        }
        if ($action === 'start') {
            $queue->setQueueStartAt($this->dateTime->gmtDate());
        }
        $queue->setQueueStatus($to)->save();
        $messages = [
            'start' => 'The newsletter is queued for sending.', 'pause' => 'The newsletter is paused.',
            'resume' => 'The newsletter is sending again.', 'cancel' => 'The newsletter is cancelled.',
        ];
        return new Result(['message' => (string) __($messages[$action]), 'status' => (string) $to, 'count' => 1]);
    }

    /**
     * @return array{0: Queue, 1: \Magento\Newsletter\Model\Template}
     */
    private function prepare(int $queueId, int $templateId): array
    {
        if ($queueId) {
            $queue = $this->load($queueId);
            return [$queue, $queue->getTemplate()];
        }
        $template = $this->templateFactory->create()->load($templateId);
        if (!$templateId || !$template->getId() || $template->getIsSystem()) {
            throw new NoSuchEntityException(__('Please correct the newsletter template and try again.'));
        }
        $queue = $this->queueFactory->create()->setTemplateId($template->getId())->setQueueStatus(Queue::STATUS_NEVER);
        return [$queue, $template];
    }

    private function load(int $queueId): Queue
    {
        $queue = $this->queueFactory->create()->load($queueId);
        if (!$queue->getId()) {
            throw new NoSuchEntityException(__('This newsletter queue no longer exists.'));
        }
        return $queue;
    }

    private function available(int $status): array
    {
        return array_keys(array_filter(self::ACTIONS, static fn ($a) => in_array($status, $a[0], true)));
    }

    private function toLocal(?string $utc): ?string
    {
        return $utc ? $this->timezone->date(new \DateTime($utc, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s') : null;
    }

    private function toUtc(string $local): ?string
    {
        if (trim($local) === '') {
            return null;
        }
        try {
            $date = new \DateTime($local, new \DateTimeZone($this->timezone->getConfigTimezone()));
        } catch (\Exception) {
            throw new InputException(__('"%1" isn\'t a valid date. Use "Y-m-d H:i:s".', $local));
        }
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
