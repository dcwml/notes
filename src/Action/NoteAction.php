<?php

declare(strict_types=1);

namespace App\Action;

use App\Http\Responder;
use App\Repository\CategoryRepository;
use App\Repository\NoteRepository;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 笔记相关：列表 / 保存 / 详情 / 删除 / 搜索
 */
final class NoteAction
{
    /** 笔记内容长度上限。DB 列是 TEXT（65535 字节），utf8mb4 最坏 4 字节/字符，留出余量 */
    private const MAX_CONTENT_LENGTH = 15000;

    public function __construct(
        private readonly NoteRepository $notes,
        private readonly CategoryRepository $categories,
    ) {
    }

    /**
     * 侧边栏数据：扁平数组，分类在前（含 parent_id/name），笔记在后（含 title/category_id）
     */
    public function getList(ServerRequestInterface $request): ResponseInterface
    {
        $userId = (int) $request->getAttribute('user_id');

        return Responder::ok(array_merge(
            $this->categories->listByUser($userId),
            $this->notes->listBriefByUser($userId),
        ));
    }

    /**
     * id>0 更新，id=0 新建
     */
    public function save(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = Validator::make($body)
            ->field('id', '笔记ID')->required()->int()->between(0, 9999999)
            ->field('title', '标题')->required()->min(1)->max(120)
            ->field('content', '内容')->max(self::MAX_CONTENT_LENGTH)
            ->field('category_id', '分类ID')->int()->between(0, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $id = $v->intValue('id');
        $title = $v->str('title');
        $content = $v->str('content');

        if ($id > 0) {
            $note = $this->notes->findById($id);
            if ($note === null || (int) $note['user_id'] !== $userId || (int) $note['status'] !== 0) {
                return Responder::fail(404, '笔记不存在');
            }
            $this->notes->updateContent($id, $title, $content);

            return Responder::ok($this->publicNote($this->notes->findById($id)));
        }

        $categoryId = $v->intValue('category_id');
        if ($categoryId > 0) {
            $category = $this->categories->findById($categoryId);
            if ($category === null || (int) $category['user_id'] !== $userId) {
                return Responder::fail(404, '分类不存在');
            }
        }
        $newId = $this->notes->insert($userId, $categoryId, $title, $content);

        return Responder::ok($this->publicNote($this->notes->findById($newId)));
    }

    public function get(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('id', '笔记ID')->required()->int()->between(1, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $note = $this->notes->findById($v->intValue('id'));
        if ($note === null || (int) $note['user_id'] !== $userId || (int) $note['status'] !== 0) {
            return Responder::fail(404, '笔记不存在');
        }

        return Responder::ok($this->publicNote($note));
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('id', '笔记ID')->required()->int()->between(1, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $note = $this->notes->findById($v->intValue('id'));
        if ($note === null || (int) $note['user_id'] !== $userId || (int) $note['status'] !== 0) {
            return Responder::fail(404, '笔记不存在');
        }
        $this->notes->softDelete($v->intValue('id'));

        return Responder::ok();
    }

    /**
     * GET /note/search?keyword=&category_id=&limit=&page=
     */
    public function search(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $v = Validator::make($params)
            ->field('keyword', '关键字')->max(100)
            ->field('category_id', '分类ID')->int()->between(0, 9999999)
            ->field('limit', '条数')->int()->between(1, 100)
            ->field('page', '页码')->int()->between(1, 1000000);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $keyword = trim($v->str('keyword'));
        $categoryId = $v->intValue('category_id');
        $limit = $v->intValue('limit', 20);
        $page = $v->intValue('page', 1);

        ['total' => $total, 'list' => $list] = $this->notes->search($userId, $keyword, $categoryId, $limit, $page);

        // 附带分类名，前端结果列表展示用
        $categoryMap = [];
        foreach ($this->categories->listByUser($userId) as $category) {
            $categoryMap[$category['id']] = ['id' => $category['id'], 'parent_id' => $category['parent_id'], 'name' => $category['name']];
        }

        $data = [];
        foreach ($list as $row) {
            $item = $this->publicNote($row);
            $item['category'] = $categoryMap[(int) $row['category_id']] ?? null;
            $data[] = $item;
        }

        return Responder::ok(['total' => $total, 'page' => $page, 'limit' => $limit, 'list' => $data]);
    }

    /**
     * 去掉 user_id 的对外笔记结构
     */
    private function publicNote(?array $note): ?array
    {
        if ($note === null) {
            return null;
        }
        unset($note['user_id']);

        return $note;
    }
}
