<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\Document;
use DateTimeImmutable;
use think\facade\Db;

class DocumentService
{
    private const STATUS_NAMES = [
        DocumentState::DRAFT => '草稿',
        DocumentState::REVIEW => '评审',
        DocumentState::EFFECTIVE => '生效',
        DocumentState::OBSOLETE => '作废',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Document::whereNull('deleted_at');
        foreach (['id', 'owner_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $docType = trim((string) ($filters['doc_type'] ?? ''));
        if ($docType !== '') {
            $query->where('doc_type', $docType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('doc_no', '%' . $keyword . '%')
                    ->whereOr('doc_name', 'like', '%' . $keyword . '%')
                    ->whereOr('version', 'like', '%' . $keyword . '%')
                    ->whereOr('remark', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('effective_date', $operator, $this->requiredDate($value, '生效日期'));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = Document::where('id', $id)->whereNull('deleted_at')->find();
            if (!$existing) {
                throw new BusinessException(4004, '体系文件不存在');
            }
        }
        if (($data['action'] ?? '') === 'link_npi') {
            if (!$existing || !array_key_exists('npi_project_id', $data)) {
                throw new BusinessException(422, '请选择记录和关联项目');
            }
            $projectId = (new NpiService())->validateLinkProject($data['npi_project_id']);
            Document::where('id', $id)->whereNull('deleted_at')->update([
                'npi_project_id' => $projectId,
                'updated_by' => $operatorId,
            ]);

            return $this->detail($id);
        }
        $targetStatus = array_key_exists('status', $data)
            ? (int) $data['status']
            : ($existing ? (int) $existing->status : DocumentState::DRAFT);

        if ($existing) {
            $currentStatus = (int) $existing->status;
            if ($targetStatus !== $currentStatus) {
                if (!DocumentState::canTransition($currentStatus, $targetStatus)) {
                    throw new BusinessException(4009, '体系文件状态不允许按该顺序流转');
                }
                $transition = ['status' => $targetStatus, 'updated_by' => $operatorId];
                if ($targetStatus === DocumentState::EFFECTIVE) {
                    $fileId = (int) ($data['file_id'] ?? $existing->file_id ?? 0);
                    $this->assertFile($fileId);
                    if ($fileId !== (int) $existing->file_id) {
                        (new FileService())->assertAttachable($fileId, '文件附件');
                    }
                    $transition['file_id'] = $fileId;
                    $transition['effective_date'] = $this->nullableDate($data['effective_date'] ?? null, '生效日期')
                        ?: date('Y-m-d');
                }
                Document::where('id', $id)->update($transition);

                return $this->detail($id);
            }
            if (!DocumentState::canEdit($currentStatus)) {
                throw new BusinessException(4009, '只有草稿状态的文件可以编辑');
            }
        } elseif ($targetStatus !== DocumentState::DRAFT) {
            throw new BusinessException(422, '新建体系文件必须从草稿状态开始');
        }

        $docNo = trim((string) ($data['doc_no'] ?? ($existing->doc_no ?? '')));
        if ($docNo === '' && !$existing) {
            $docNo = (new CodeRuleService())->next('DOC');
        }
        $docName = trim((string) ($data['doc_name'] ?? ($existing->doc_name ?? '')));
        $docType = $this->nullableText($data['doc_type'] ?? ($existing->doc_type ?? null), '文件类型', 32);
        $version = trim((string) ($data['version'] ?? ($existing->version ?? 'V1.0')));
        $effectiveDate = array_key_exists('effective_date', $data)
            ? $this->nullableDate($data['effective_date'], '生效日期')
            : ($existing->effective_date ?? null);
        $ownerId = (int) ($data['owner_id'] ?? ($existing->owner_id ?? $operatorId));
        $fileId = (int) ($data['file_id'] ?? ($existing->file_id ?? 0)) ?: null;
        $remark = $this->nullableText($data['remark'] ?? ($existing->remark ?? null), '备注', 255);

        $this->assertText($docNo, '文件编号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $docNo)) {
            throw new BusinessException(422, '文件编号只能包含字母、数字、点、下划线和连字符');
        }
        $this->assertText($docName, '文件名称', 128);
        $this->assertText($version, '版本', 32);
        if ($docType !== null && !in_array($docType, DocumentState::TYPES, true)) {
            throw new BusinessException(422, '文件类型只能为 SIP、PFMEA、控制计划、程序文件或记录');
        }
        if ($ownerId > 0 && !Db::name('user')->where('id', $ownerId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '编制人不存在');
        }
        if ($fileId !== null && !Db::name('file')->where('id', $fileId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '文件附件不存在');
        }
        if ($fileId !== null && $fileId !== (int) ($existing->file_id ?? 0)) {
            (new FileService())->assertAttachable($fileId, '文件附件');
        }
        $duplicate = Db::name('document')->where('doc_no', $docNo);
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '文件编号已存在');
        }

        $values = [
            'doc_no' => $docNo,
            'doc_name' => $docName,
            'doc_type' => $docType,
            'version' => $version,
            'effective_date' => $effectiveDate,
            'owner_id' => $ownerId ?: null,
            'file_id' => $fileId,
            'status' => $existing ? (int) $existing->status : DocumentState::DRAFT,
            'remark' => $remark,
            'updated_by' => $operatorId,
        ];
        if ($existing) {
            Document::where('id', $id)->update($values);
        } else {
            $values['created_by'] = $operatorId;
            $id = (int) Document::create($values)->getKey();
        }

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '体系文件不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['owner_id'] ?? 0),
            $rows
        ))));
        $fileIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['file_id'] ?? 0),
            $rows
        ))));
        $owners = $ownerIds === [] ? [] : Db::name('user')->whereIn('id', $ownerIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $files = $fileIds === [] ? [] : Db::name('file')->whereIn('id', $fileIds)
            ->whereNull('deleted_at')->field('id,file_name,file_path')->select()->toArray();
        $ownerMap = array_column($owners, null, 'id');
        $fileMap = array_column($files, null, 'id');

        foreach ($rows as &$row) {
            $owner = $ownerMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $file = $fileMap[(int) ($row['file_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['file_name'] = $file['file_name'] ?? null;
            $row['file_path'] = $file['file_path'] ?? null;
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['can_edit'] = DocumentState::canEdit($status);
            $row['can_review'] = $status === DocumentState::DRAFT;
            $row['can_publish'] = $status === DocumentState::REVIEW;
            $row['can_obsolete'] = $status === DocumentState::EFFECTIVE;
            $row['next_action'] = match ($status) {
                DocumentState::DRAFT => 'SUBMIT_REVIEW',
                DocumentState::REVIEW => 'PUBLISH',
                DocumentState::EFFECTIVE => 'OBSOLETE',
                default => 'CLOSED',
            };
        }
    }

    private function assertFile(int $fileId): void
    {
        if ($fileId <= 0 || !Db::name('file')->where('id', $fileId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4009, '发布生效前必须关联有效的文件附件');
        }
    }

    private function assertText(string $value, string $label, int $maxLength): void
    {
        if ($value === '' || mb_strlen($value) > $maxLength) {
            throw new BusinessException(422, $label . '不能为空且不能超过 ' . $maxLength . ' 字');
        }
    }

    private function nullableText(mixed $value, string $label, int $maxLength): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $maxLength) {
            throw new BusinessException(422, $label . '不能超过 ' . $maxLength . ' 字');
        }

        return $text;
    }

    private function nullableDate(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }

        return $this->requiredDate($text, $label);
    }

    private function requiredDate(string $value, string $label): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $value;
    }
}
