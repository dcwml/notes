<?php

declare(strict_types=1);

namespace App\Action;

use App\Http\Responder;
use App\Repository\CategoryRepository;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 分类（文件夹）相关：列表 / 新建 / 重命名 / 移动
 */
final class CategoryAction
{
    public function __construct(private readonly CategoryRepository $categories)
    {
    }

    public function list(ServerRequestInterface $request): ResponseInterface
    {
        $userId = (int) $request->getAttribute('user_id');

        return Responder::ok(['list' => $this->categories->listByUser($userId)]);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('parent', '父级分类ID')->required()->int()->between(0, 9999999)
            ->field('name', '分类名')->required()->min(1)->max(64);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $parentId = $v->intValue('parent');
        if ($parentId > 0) {
            $parent = $this->categories->findById($parentId);
            if ($parent === null || (int) $parent['user_id'] !== $userId) {
                return Responder::fail(404, '父级分类不存在');
            }
        }

        $id = $this->categories->insert($userId, $parentId, $v->str('name'));

        return Responder::ok(['id' => $id]);
    }

    public function rename(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('id', '分类ID')->required()->int()->between(1, 9999999)
            ->field('name', '分类名')->required()->min(1)->max(64);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $category = $this->categories->findById($v->intValue('id'));
        if ($category === null || (int) $category['user_id'] !== $userId) {
            return Responder::fail(404, '分类不存在');
        }
        $this->categories->rename($v->intValue('id'), $v->str('name'));

        return Responder::ok(['id' => $v->intValue('id')]);
    }

    public function move(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('id', '分类ID')->required()->int()->between(1, 9999999)
            ->field('parent', '目标分类ID')->required()->int()->between(0, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $id = $v->intValue('id');
        $parentId = $v->intValue('parent');

        if ($id === $parentId) {
            return Responder::fail(400, '不能移动到自身');
        }

        $category = $this->categories->findById($id);
        if ($category === null || (int) $category['user_id'] !== $userId) {
            return Responder::fail(404, '分类不存在');
        }

        if ($parentId > 0) {
            $parent = $this->categories->findById($parentId);
            if ($parent === null || (int) $parent['user_id'] !== $userId) {
                return Responder::fail(404, '目标分类不存在');
            }
            // 目标不能是自己（子孙分类会引起前端树无限递归）
            $cursor = $parentId;
            while ($cursor > 0) {
                if ($cursor === $id) {
                    return Responder::fail(400, '不能移动到自己的子分类');
                }
                $ancestor = $this->categories->findById($cursor);
                if ($ancestor === null) {
                    break;
                }
                $cursor = (int) $ancestor['parent_id'];
            }
        }

        $this->categories->move($id, $parentId);

        return Responder::ok(['id' => $id]);
    }
}
