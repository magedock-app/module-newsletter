<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use MageDock\Newsletter\Api\TemplateManagementInterface;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\Validator\EmailAddress;
use Magento\Newsletter\Model\ResourceModel\Template\CollectionFactory;
use Magento\Newsletter\Model\Template;
use Magento\Newsletter\Model\TemplateFactory;

/**
 * Same steps as Magento_Newsletter's Template grid, Save and Delete.
 */
class TemplateManagement implements TemplateManagementInterface
{
    private const RESOURCE = 'Magento_Newsletter::template';
    private const TYPES = [TemplateTypesInterface::TYPE_HTML => 'html', TemplateTypesInterface::TYPE_TEXT => 'text'];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly TemplateFactory $templateFactory,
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
        $query = GridQuery::fromParams($page, $pageSize, $sort ?: 'template_id', $sort ? $dir : 'desc', $search, $filters);
        $columns = [
            'template_id' => ['label' => 'ID', 'type' => 'number'],
            'code' => ['label' => 'Template', 'type' => 'text', 'field' => 'template_code', 'search' => true],
            'added_at' => ['label' => 'Added', 'type' => 'datetime'],
            'modified_at' => ['label' => 'Updated', 'type' => 'datetime'],
            'subject' => ['label' => 'Subject', 'type' => 'text', 'field' => 'template_subject', 'search' => true],
            'sender' => ['label' => 'Sender', 'type' => 'text', 'field' => 'template_sender_email', 'search' => true],
            'type' => ['label' => 'Template Type', 'type' => 'options', 'field' => 'template_type', 'options' => self::TYPES],
        ];
        return new Result($this->gridBuilder->fromCollection(
            $this->collectionFactory->create()->useOnlyActual(),
            $columns,
            $query,
            static fn ($item) => [
                'template_id' => (int) $item->getTemplateId(),
                'code' => $item->getTemplateCode(),
                'added_at' => $item->getAddedAt(),
                'modified_at' => $item->getModifiedAt(),
                'subject' => $item->getTemplateSubject(),
                'sender' => trim(sprintf('%s [%s]', $item->getTemplateSenderName(), $item->getTemplateSenderEmail())),
                'type' => (string) $item->getTemplateType(),
            ],
            'template_id'
        ));
    }

    /**
     * @inheritdoc
     */
    public function get(int $templateId): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $template = $templateId ? $this->load($templateId) : $this->templateFactory->create();
        $isText = $templateId && (int) $template->getTemplateType() === TemplateTypesInterface::TYPE_TEXT;
        $fields = [
            ['id' => 'code', 'label' => 'Template Name', 'type' => 'text', 'value' => $template->getTemplateCode(), 'required' => true],
            ['id' => 'subject', 'label' => 'Template Subject', 'type' => 'text', 'value' => $template->getTemplateSubject(), 'required' => true],
            ['id' => 'sender_name', 'label' => 'Sender Name', 'type' => 'text', 'value' => $template->getTemplateSenderName(), 'required' => true],
            ['id' => 'sender_email', 'label' => 'Sender Email', 'type' => 'email', 'value' => $template->getTemplateSenderEmail(), 'required' => true],
            ['id' => 'text', 'label' => 'Template Content', 'type' => $isText ? 'textarea' : 'html', 'value' => $template->getTemplateText(), 'required' => true],
        ];
        if (!$isText) {
            $fields[] = ['id' => 'styles', 'label' => 'Template Styles', 'type' => 'textarea', 'value' => $template->getTemplateStyles()];
        }
        return new Result([
            'id' => $templateId ?: null,
            'label' => $templateId ? 'Edit Template' : 'New Template',
            'template_type' => $templateId ? self::TYPES[(int) $template->getTemplateType()] ?? 'html' : 'html',
            'can_delete' => $templateId > 0,
            'can_queue' => $templateId > 0 && $this->guard->allows('Magento_Newsletter::queue'),
            'groups' => [['id' => 'base_fieldset', 'label' => 'Template Information', 'groups' => [], 'fields' => $fields]],
        ]);
    }

    /**
     * @inheritdoc
     */
    public function save(int $templateId, $values): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $values = $this->guard->values($values);
        $template = $templateId ? $this->load($templateId) : $this->templateFactory->create();
        $map = ['subject' => 'template_subject', 'code' => 'template_code', 'sender_email' => 'template_sender_email',
            'sender_name' => 'template_sender_name', 'text' => 'template_text', 'styles' => 'template_styles'];
        foreach ($map as $key => $field) {
            if (array_key_exists($key, $values)) {
                $template->setData($field, $values[$key]);
            }
        }
        $template->setModifiedAt($this->dateTime->gmtDate());
        if (!$template->getId()) {
            $template->setTemplateType(TemplateTypesInterface::TYPE_HTML);
        }
        if (!empty($values['convert_to_text'])) {
            $template->setTemplateType(TemplateTypesInterface::TYPE_TEXT);
            $template->setTemplateStyles('');
        }
        if (!empty($values['save_as_new'])) {
            $template->setId(null);
        }
        // Checked here first: Template::validate() in Magento 2.4.9 fails with a PHP error on invalid input.
        $required = ['Template Name' => 'template_code', 'Template Subject' => 'template_subject',
            'Sender Name' => 'template_sender_name', 'Sender Email' => 'template_sender_email', 'Template Content' => 'template_text'];
        foreach ($required as $label => $field) {
            if (trim((string) $template->getData($field)) === '') {
                throw new InputException(__('"%1" is required. Enter and try again.', $label));
            }
        }
        if (!(new EmailAddress())->isValid((string) $template->getTemplateSenderEmail())) {
            throw new InputException(__('"%1" isn\'t a valid email address.', $template->getTemplateSenderEmail()));
        }
        $template->save();
        return new Result(['message' => (string) __('The newsletter template has been saved.'), 'id' => (int) $template->getId()]);
    }

    /**
     * @inheritdoc
     */
    public function delete(int $templateId): ResultInterface
    {
        $this->guard->require(self::RESOURCE);
        $this->load($templateId)->delete();
        return new Result(['message' => (string) __('The newsletter template has been deleted.'), 'count' => 1]);
    }

    private function load(int $templateId): Template
    {
        $template = $this->templateFactory->create()->load($templateId);
        if (!$template->getId() || $template->getIsSystem()) {
            throw new NoSuchEntityException(__('This newsletter template no longer exists.'));
        }
        return $template;
    }
}
