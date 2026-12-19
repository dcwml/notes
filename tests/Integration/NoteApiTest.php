<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\IntegrationTestCase;

/**
 * 笔记 CRUD + 搜索 + 越权隔离 + LIKE 转义
 */
final class NoteApiTest extends IntegrationTestCase
{
    private function createNote(string $token, string $title, string $content = '', int $categoryId = 0): array
    {
        return $this->call('POST', '/note/save', [
            'id' => 0, 'title' => $title, 'content' => $content, 'category_id' => $categoryId,
        ], $this->authHeaders($token));
    }

    public function testNoteCrudLifecycle(): void
    {
        $alice = $this->registerAndLogin();

        $cat = $this->call('POST', '/category/create', ['parent' => 0, 'name' => '工作'], $this->authHeaders($alice['token']));
        $catId = (int) $cat['body']['data']['id'];

        $created = $this->createNote($alice['token'], '会议纪要', '周三的会议内容', $catId);
        $this->assertSame(0, $created['body']['code']);
        $noteId = (int) $created['body']['data']['id'];
        $this->assertGreaterThan(0, $noteId);
        $this->assertArrayNotHasKey('user_id', $created['body']['data'], 'user_id 不能出现在响应里');

        // 列表：扁平数组，分类在前笔记在后
        $list = $this->call('POST', '/note/get_list', [], $this->authHeaders($alice['token']));
        $data = $list['body']['data'];
        $this->assertSame('工作', $data[0]['name']);
        $this->assertSame('会议纪要', $data[1]['title']);
        $this->assertArrayNotHasKey('content', $data[1], '列表里的笔记不应带正文');
        $this->assertSame(0, $data[1]['status']);

        // 详情带正文
        $detail = $this->call('POST', '/note/get', ['id' => $noteId], $this->authHeaders($alice['token']));
        $this->assertSame('周三的会议内容', $detail['body']['data']['content']);

        // 更新
        $updated = $this->call('POST', '/note/save', [
            'id' => $noteId, 'title' => '会议纪要(改)', 'content' => '更新后的内容',
        ], $this->authHeaders($alice['token']));
        $this->assertSame('会议纪要(改)', $updated['body']['data']['title']);

        // 删除（软删除）：列表消失、详情 404
        $this->assertSame(0, $this->call('POST', '/note/delete', ['id' => $noteId], $this->authHeaders($alice['token']))['body']['code']);
        $listAfter = $this->call('POST', '/note/get_list', [], $this->authHeaders($alice['token']));
        $this->assertCount(1, $listAfter['body']['data']); // 只剩分类
        $this->assertSame(404, $this->call('POST', '/note/get', ['id' => $noteId], $this->authHeaders($alice['token']))['status']);
    }

    public function testSaveValidation(): void
    {
        $alice = $this->registerAndLogin();

        $noId = $this->call('POST', '/note/save', ['title' => 'x'], $this->authHeaders($alice['token']));
        $this->assertSame(400, $noId['status']);

        $emptyTitle = $this->call('POST', '/note/save', ['id' => 0, 'title' => ''], $this->authHeaders($alice['token']));
        $this->assertSame(400, $emptyTitle['status']);

        $tooLongContent = $this->createNote($alice['token'], 't', str_repeat('字', 15001));
        $this->assertSame(400, $tooLongContent['status']);

        $badId = $this->call('POST', '/note/save', ['id' => 'abc', 'title' => 't'], $this->authHeaders($alice['token']));
        $this->assertSame(400, $badId['status']);
    }

    public function testOwnershipIsolation(): void
    {
        $alice = $this->registerAndLogin('alice');
        $bob = $this->registerAndLogin('bob');

        $cat = $this->call('POST', '/category/create', ['parent' => 0, 'name' => 'A的分类'], $this->authHeaders($alice['token']));
        $catId = (int) $cat['body']['data']['id'];
        $created = $this->createNote($alice['token'], 'A的笔记', '机密', $catId);
        $noteId = (int) $created['body']['data']['id'];

        // bob 直接读 / 改 / 删 alice 的笔记都按「不存在」处理
        $this->assertSame(404, $this->call('POST', '/note/get', ['id' => $noteId], $this->authHeaders($bob['token']))['status']);
        $this->assertSame(404, $this->call('POST', '/note/save', ['id' => $noteId, 'title' => '篡改'], $this->authHeaders($bob['token']))['status']);
        $this->assertSame(404, $this->call('POST', '/note/delete', ['id' => $noteId], $this->authHeaders($bob['token']))['status']);

        // bob 把笔记挂到 alice 的分类上也不行
        $this->assertSame(404, $this->createNote($bob['token'], 'B的笔记', '', $catId)['status']);

        // alice 的数据没被破坏
        $detail = $this->call('POST', '/note/get', ['id' => $noteId], $this->authHeaders($alice['token']));
        $this->assertSame('A的笔记', $detail['body']['data']['title']);
    }

    public function testSearchWithWildcardEscapingAndPaging(): void
    {
        $alice = $this->registerAndLogin();

        $this->createNote($alice['token'], '100%纯果汁', '成分 100% 天然');
        $this->createNote($alice['token'], '百分百咖啡', '不加糖');
        $this->createNote($alice['token'], 'note_1', '下划线文件名');
        $this->createNote($alice['token'], '随便', '占位');

        // 「100%」必须按字面量匹配，不能把 % 当通配符扩大范围
        $ret = $this->call('GET', '/note/search?keyword=' . urlencode('100%'), null, $this->authHeaders($alice['token']));
        $this->assertSame(0, $ret['body']['code']);
        $this->assertSame(1, $ret['body']['data']['total']);
        $this->assertSame('100%纯果汁', $ret['body']['data']['list'][0]['title']);
        $this->assertNull($ret['body']['data']['list'][0]['category'], '挂在根目录的笔记没有分类信息');
        $this->assertArrayNotHasKey('user_id', $ret['body']['data']['list'][0]);

        // 下划线按字面量匹配
        $ret = $this->call('GET', '/note/search?keyword=' . urlencode('_1'), null, $this->authHeaders($alice['token']));
        $this->assertSame(1, $ret['body']['data']['total']);
        $this->assertSame('note_1', $ret['body']['data']['list'][0]['title']);

        // 内容也能搜到
        $ret = $this->call('GET', '/note/search?keyword=' . urlencode('不加糖'), null, $this->authHeaders($alice['token']));
        $this->assertSame(1, $ret['body']['data']['total']);

        // 分页：limit=2 page=2
        $ret = $this->call('GET', '/note/search?keyword=&limit=2&page=2', null, $this->authHeaders($alice['token']));
        $this->assertSame(4, $ret['body']['data']['total']);
        $this->assertCount(2, $ret['body']['data']['list']);
        $this->assertSame(2, $ret['body']['data']['page']);

        // 空用户搜不到别人的笔记
        $bob = $this->registerAndLogin('bob');
        $ret = $this->call('GET', '/note/search?keyword=' . urlencode('果汁'), null, $this->authHeaders($bob['token']));
        $this->assertSame(0, $ret['body']['data']['total']);

        // 参数校验
        $this->assertSame(400, $this->call('GET', '/note/search?limit=999', null, $this->authHeaders($alice['token']))['status']);
    }
}
