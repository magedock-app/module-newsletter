<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use MageDock\Core\Api\ExtensionInterface;
use MageDock\Core\Model\Grid\GridQuery;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;

/**
 * What MageDock_Newsletter adds to the app: Marketing > Communications and Reports > Marketing > Newsletter Problem Reports.
 */
class Extension implements ExtensionInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ModuleManager $moduleManager
    ) {
    }

    public function getCode(): string
    {
        return 'newsletter';
    }

    public function getModuleName(): string
    {
        return 'MageDock_Newsletter';
    }

    public function getProtocol(): int
    {
        return 1;
    }

    public function isAvailable(): bool
    {
        return $this->moduleManager->isEnabled('Magento_Newsletter');
    }

    public function getDefinition(): array
    {
        $menu = [];
        $communications = ['section' => 'marketing', 'group' => 'groupCommunications', 'group_title' => 'Communications'];
        if ($this->authorization->isAllowed('Magento_Newsletter::template')) {
            $menu[] = $communications + ['id' => 'newsletter_templates', 'admin_menu_id' => 'Magento_Newsletter::newsletter_template',
                'title' => 'Newsletter Templates', 'icon' => ['ios' => 'doc.richtext', 'android' => 'article'], 'screen' => 'newsletter.templates'];
        }
        if ($this->authorization->isAllowed('Magento_Newsletter::queue')) {
            $menu[] = $communications + ['id' => 'newsletter_queue', 'admin_menu_id' => 'Magento_Newsletter::newsletter_queue',
                'title' => 'Newsletter Queue', 'icon' => ['ios' => 'paperplane', 'android' => 'send'], 'screen' => 'newsletter.queue'];
        }
        if ($this->authorization->isAllowed('Magento_Newsletter::subscriber')) {
            $menu[] = $communications + ['id' => 'newsletter_subscribers', 'admin_menu_id' => 'Magento_Newsletter::newsletter_subscriber',
                'title' => 'Newsletter Subscribers', 'icon' => ['ios' => 'envelope.badge', 'android' => 'mark_email_read'], 'screen' => 'newsletter.subscribers'];
        }
        if ($this->authorization->isAllowed('Magento_Newsletter::problem')) {
            $menu[] = ['section' => 'reports', 'group' => 'groupReportsMarketing', 'group_title' => 'Marketing',
                'id' => 'newsletter_problems', 'admin_menu_id' => 'Magento_Newsletter::newsletter_problem',
                'title' => 'Newsletter Problem Reports', 'icon' => ['ios' => 'exclamationmark.bubble', 'android' => 'report'], 'screen' => 'newsletter.problems'];
        }

        $acl = 'MageDock_Newsletter::newsletter';
        $queueRowActions = [];
        foreach (['start' => ['Start', ['0', '4']], 'pause' => ['Pause', ['1']], 'resume' => ['Resume', ['4']], 'cancel' => ['Cancel', ['1']]] as $id => [$label, $statuses]) {
            $queueRowActions[] = ['id' => $id, 'label' => $label, 'endpoint' => 'newsletter.queue.action', 'id_param' => 'queueId',
                'body' => ['action' => $id], 'visible_if' => ['status' => $statuses]] + ($id === 'cancel' ? ['destructive' => true, 'confirm' => 'Are you sure you want to cancel this newsletter?'] : []);
        }
        return [
            'title' => 'Newsletters',
            'menu' => $menu,
            'screens' => [
                'newsletter.subscribers' => [
                    'type' => 'grid', 'title' => 'Newsletter Subscribers', 'load' => 'newsletter.subscribers.list', 'selectable' => true,
                    'item_link' => ['field' => 'customer_id', 'app_screen' => 'customers.customer.form', 'param' => 'id'],
                    'mass_actions' => [
                        ['id' => 'unsubscribe', 'label' => 'Unsubscribe', 'endpoint' => 'newsletter.subscribers.unsubscribe', 'ids_param' => 'ids'],
                        ['id' => 'delete', 'label' => 'Delete', 'endpoint' => 'newsletter.subscribers.delete', 'ids_param' => 'ids',
                            'confirm' => 'Are you sure you want to delete the selected subscriber(s)?', 'destructive' => true],
                    ],
                ],
                'newsletter.templates' => [
                    'type' => 'grid', 'title' => 'Newsletter Templates', 'load' => 'newsletter.templates.list',
                    'item_screen' => 'newsletter.template.form', 'item_param' => 'templateId',
                    'buttons' => [['id' => 'add', 'label' => 'Add New Template', 'screen' => 'newsletter.template.form', 'params' => ['templateId' => 0], 'endpoint' => 'newsletter.templates.save', 'primary' => true]],
                    'row_actions' => [['id' => 'queue', 'label' => 'Queue Newsletter...', 'screen' => 'newsletter.queue.form',
                        'params' => ['queueId' => 0], 'row_params' => ['templateId' => 'template_id'], 'endpoint' => 'newsletter.queue.save']],
                ],
                'newsletter.template.form' => [
                    'type' => 'form', 'load' => 'newsletter.templates.get',
                    // Save takes values.save_as_new (Save As) and values.convert_to_text (Convert to Plain Text).
                    'actions' => ['save' => 'newsletter.templates.save', 'delete' => 'newsletter.templates.delete'],
                    'buttons' => [
                        ['id' => 'save_as', 'label' => 'Save As', 'endpoint' => 'newsletter.templates.save', 'values' => ['save_as_new' => true], 'visible_if' => ['can_delete' => true]],
                        ['id' => 'convert', 'label' => 'Convert to Plain Text', 'endpoint' => 'newsletter.templates.save', 'values' => ['convert_to_text' => true],
                            'visible_if' => ['template_type' => 'html', 'can_delete' => true], 'confirm' => 'Are you sure you want to strip tags?'],
                        ['id' => 'queue', 'label' => 'Queue Newsletter', 'screen' => 'newsletter.queue.form', 'params' => ['queueId' => 0],
                            'payload_params' => ['templateId' => 'id'], 'endpoint' => 'newsletter.queue.save', 'visible_if' => ['can_queue' => true]],
                    ],
                    'delete_confirm' => 'Are you sure you want to delete this template?',
                ],
                'newsletter.queue' => [
                    'type' => 'grid', 'title' => 'Newsletter Queue', 'load' => 'newsletter.queue.list',
                    'item_screen' => 'newsletter.queue.form', 'item_param' => 'queueId',
                    'row_actions' => $queueRowActions,
                ],
                'newsletter.queue.form' => [
                    'type' => 'form', 'load' => 'newsletter.queue.get',
                    // "can_save" false: show read-only. "actions" in the payload lists start/pause/resume/cancel for this queue.
                    'actions' => ['save' => 'newsletter.queue.save', 'action' => 'newsletter.queue.action'],
                    'buttons' => [['id' => 'save_resume', 'label' => 'Save and Resume', 'endpoint' => 'newsletter.queue.save',
                        'values' => ['resume' => true], 'visible_if' => ['can_resume' => true]]],
                ],
                'newsletter.problems' => [
                    'type' => 'grid', 'title' => 'Newsletter Problems Report', 'load' => 'newsletter.problems.list', 'selectable' => true,
                    'mass_actions' => [
                        ['id' => 'unsubscribe', 'label' => 'Unsubscribe Selected', 'endpoint' => 'newsletter.problems.unsubscribe', 'ids_param' => 'ids'],
                        ['id' => 'delete', 'label' => 'Delete Selected Problems', 'endpoint' => 'newsletter.problems.delete', 'ids_param' => 'ids', 'destructive' => true],
                    ],
                ],
            ],
            'endpoints' => [
                'newsletter.subscribers.list' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/subscribers', 'query' => GridQuery::PARAMS, 'acl' => $acl],
                'newsletter.subscribers.unsubscribe' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/subscribers/unsubscribe', 'body' => ['ids'], 'acl' => $acl],
                'newsletter.subscribers.delete' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/subscribers/delete', 'body' => ['ids'], 'acl' => $acl],
                'newsletter.templates.list' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/templates', 'query' => GridQuery::PARAMS, 'acl' => $acl],
                'newsletter.templates.get' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/templates/:templateId', 'acl' => $acl],
                'newsletter.templates.save' => ['method' => 'PUT', 'path' => '/V1/magedock/newsletter/templates/save', 'body' => ['templateId', 'values'], 'acl' => $acl],
                'newsletter.templates.delete' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/templates/delete', 'body' => ['templateId'], 'acl' => $acl],
                'newsletter.queue.list' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/queue', 'query' => GridQuery::PARAMS, 'acl' => $acl],
                'newsletter.queue.get' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/queue/:queueId', 'query' => ['templateId'], 'acl' => $acl],
                'newsletter.queue.save' => ['method' => 'PUT', 'path' => '/V1/magedock/newsletter/queue/save', 'body' => ['queueId', 'templateId', 'values'], 'acl' => $acl],
                'newsletter.queue.action' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/queue/action', 'body' => ['queueId', 'action'], 'acl' => $acl],
                'newsletter.problems.list' => ['method' => 'GET', 'path' => '/V1/magedock/newsletter/problems', 'query' => GridQuery::PARAMS, 'acl' => $acl],
                'newsletter.problems.unsubscribe' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/problems/unsubscribe', 'body' => ['ids'], 'acl' => $acl],
                'newsletter.problems.delete' => ['method' => 'POST', 'path' => '/V1/magedock/newsletter/problems/delete', 'body' => ['ids'], 'acl' => $acl],
            ],
        ];
    }
}
