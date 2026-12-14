<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Api;

use MageDock\Core\Api\Data\ResultInterface;

/**
 * Marketing > Newsletter Templates.
 */
interface TemplateManagementInterface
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
     * @param int $templateId 0 = new
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function get(int $templateId): ResultInterface;

    /**
     * @param int $templateId 0 = new
     * @param mixed $values code, subject, sender_name, sender_email, text, styles; save_as_new, convert_to_text
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function save(int $templateId, $values): ResultInterface;

    /**
     * @param int $templateId
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function delete(int $templateId): ResultInterface;
}
