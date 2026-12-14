<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Api;

use MageDock\Core\Api\Data\ResultInterface;

/**
 * Marketing > Newsletter Queue.
 */
interface QueueManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $sort
     * @param string $dir
     * @param string $search
     * @param string $filters JSON object
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function getList(
        int $page = 1,
        int $pageSize = 20,
        string $sort = '',
        string $dir = '',
        string $search = '',
        string $filters = ''
    ): ResultInterface;

    /**
     * @param int $queueId 0 = new newsletter from templateId
     * @param int $templateId
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function get(int $queueId, int $templateId = 0): ResultInterface;

    /**
     * @param int $queueId 0 = queue a new newsletter from templateId
     * @param mixed $values start_at, stores, subject, sender_name, sender_email, text, styles; resume
     * @param int $templateId
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function save(int $queueId, $values, int $templateId = 0): ResultInterface;

    /**
     * @param int $queueId
     * @param string $action start, pause, resume or cancel
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function runAction(int $queueId, string $action): ResultInterface;
}
