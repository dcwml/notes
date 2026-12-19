<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\IntegrationTestCase;

/**
 * 分类：列表 / 新建 / 重命名 / 移动（含防循环移动）
 */
final class CategoryApiTest extends IntegrationTestCase
{
    public function testCategoryLifecycle(): void
    {
        $alice = $this->registerAndLogin();
        $h = $this->authHeaders($alice['token']);

        $root = $this->call('POST', '/category/create', ['parent' => 0, 'name' => '根分类'], $h);
        $rootId = (int) $root['body']['data']['id'];

        $child = $this->call('POST', '/category/create', ['parent' => $rootId, 'name' => '子分类'], $h);
        $childId = (int) $child['body']['data']['id'];

        $list = $this->call('POST', '/category/list', [], $h);
        $this->assertSame(0, $list['body']['code']);
        $this->assertCount(2, $list['body']['data']['list']);
        $this->assertSame('根分类', $list['body']['data']['list'][0]['name']);

        $this->assertSame(0, $this->call('POST', '/category/rename', ['id' => $childId, 'name' => '改名了'], $h)['body']['code']);
        $list = $this->call('POST', '/category/list', [], $h);
        $this->assertSame('改名了', $list['body']['data']['list'][1]['name']);

        // 移动到顶层
        $this->assertSame(0, $this->call('POST', '/category/move', ['id' => $childId, 'parent' => 0], $h)['body']['code']);
    }

    public function testMoveRejectsCyclesAndSelf(): void
    {
        $alice = $this->registerAndLogin();
        $h = $this->authHeaders($alice['token']);

        $rootId = (int) $this->call('POST', '/category/create', ['parent' => 0, 'name' => 'A'], $h)['body']['data']['id'];
        $childId = (int) $this->call('POST', '/category/create', ['parent' => $rootId, 'name' => 'B'], $h)['body']['data']['id'];

        $this->assertSame(400, $this->call('POST', '/category/move', ['id' => $rootId, 'parent' => $rootId], $h)['status']);
        // 不能把 A 移到它的子孙 B 下面
        $this->assertSame(400, $this->call('POST', '/category/move', ['id' => $rootId, 'parent' => $childId], $h)['status']);
        // B 移到 A 下面是正常的（本来就是）
        $this->assertSame(0, $this->call('POST', '/category/move', ['id' => $childId, 'parent' => $rootId], $h)['body']['code']);
    }

    public function testOwnershipAndValidation(): void
    {
        $alice = $this->registerAndLogin('alice');
        $bob = $this->registerAndLogin('bob');
        $aliceH = $this->authHeaders($alice['token']);
        $bobH = $this->authHeaders($bob['token']);

        $catId = (int) $this->call('POST', '/category/create', ['parent' => 0, 'name' => 'A的分类'], $aliceH)['body']['data']['id'];

        // bob 触碰 alice 的分类
        $this->assertSame(404, $this->call('POST', '/category/rename', ['id' => $catId, 'name' => '改名'], $bobH)['status']);
        $this->assertSame(404, $this->call('POST', '/category/move', ['id' => $catId, 'parent' => 0], $bobH)['status']);
        $this->assertSame(404, $this->call('POST', '/category/create', ['parent' => $catId, 'name' => '挂到A下面'], $bobH)['status']);

        // 校验：名字超长、非整数 parent
        $this->assertSame(400, $this->call('POST', '/category/create', ['parent' => 0, 'name' => str_repeat('字', 65)], $aliceH)['status']);
        $this->assertSame(400, $this->call('POST', '/category/create', ['parent' => 'abc', 'name' => 'x'], $aliceH)['status']);
        $this->assertSame(400, $this->call('POST', '/category/rename', ['id' => $catId, 'name' => str_repeat('字', 65)], $aliceH)['status']);
    }
}
