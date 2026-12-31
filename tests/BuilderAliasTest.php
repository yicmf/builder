<?php

namespace yicmf\builder\tests;

use PHPUnit\Framework\TestCase;
use yicmf\builder\Edit;
use yicmf\builder\edit\FormItemBuilder;

/**
 * builder「字段@别名」（setTrigger 同字段多控件）单元测试
 *
 * 登记：agents/unit/2026-11-28_builder触发别名.md
 * 覆盖：
 *  A key() @ 解析边界（无 @ / 多 @ explode limit 2 / 数组 field 守卫 / alias 含逗号口径）
 *  B _formatRadioTrigger 的 alias_show/alias_hide 生成（纯别名 / 混排 / 去重 / 无别名空串）
 *  C _formatData jquery_id 别名收敛（field@alias 的 md5 与 setTrigger 原文一致）
 *  D 模板 JS 行为（初始显隐/切换/提交/required）为浏览器人工项，源码契约钉住 notempty 三块
 *  E 存量防漂移：无别名表单 jquery_id 走原路径，md5 输入逐字节不变
 */
class BuilderAliasTest extends TestCase
{
    // ==================== 基础设施 ====================

    private function makeEdit(string $namespace = 'utns'): Edit
    {
        $ref = new \ReflectionClass(Edit::class);
        $edit = $ref->newInstanceWithoutConstructor();
        $np = new \ReflectionProperty(Edit::class, '_namespace');
        $np->setValue($edit, $namespace);
        return $edit;
    }

    private function invoke(object $object, string $method, array $args = [])
    {
        $ref = new \ReflectionMethod($object, $method);
        return $ref->invokeArgs($object, $args);
    }

    private function jqueryMd5(string $field, string $namespace = 'utns'): string
    {
        return 'trigger_' . md5($namespace) . '_' . md5($field);
    }

    // ==================== A 层：key() @ 解析边界 ====================

    public function testKeyParsesAliasAndKeepsFieldName(): void
    {
        $builder = new FormItemBuilder();
        $builder->key('relation_id@modular', '关联版块', '', 'select');
        $list = $builder->getKeyList();
        $this->assertSame('relation_id', $list[0]['field'], 'name/提交/取值使用原字段名');
        $this->assertSame('modular', $list[0]['alias'], '别名单独存储');
    }

    public function testKeyWithoutAliasHasNullAlias(): void
    {
        $builder = new FormItemBuilder();
        $builder->key('title', '标题', '', 'text');
        $list = $builder->getKeyList();
        $this->assertSame('title', $list[0]['field']);
        $this->assertNull($list[0]['alias'], '无别名字段 alias=null');
    }

    public function testKeyMultipleAtSignsTakeFirstSegment(): void
    {
        $builder = new FormItemBuilder();
        $builder->key('config@1@2', '配置', '', 'select');
        $list = $builder->getKeyList();
        $this->assertSame('config', $list[0]['field']);
        $this->assertSame('1@2', $list[0]['alias'], 'explode limit 2：多 @ 时余下整段作别名');
    }

    public function testKeyArrayFieldIsGuardAgainstAliasParsing(): void
    {
        $builder = new FormItemBuilder();
        $field = ['a', 'b'];
        $builder->key($field, '数组字段', '', 'text');
        $list = $builder->getKeyList();
        $this->assertSame(['a', 'b'], $list[0]['field'], '数组 field 原样保留');
        $this->assertNull($list[0]['alias'], '数组 field 不做 @ 解析');
    }

    public function testKeyAliasWithCommaKeptVerbatim(): void
    {
        // 口径固化：源码不对 alias 的逗号做约束，但 setTrigger 用逗号分隔参与者，
        // 含逗号别名会导致 show/hide 解析歧义（规范禁止），此处固化「key 原样保留」行为。
        $builder = new FormItemBuilder();
        $builder->key('relation_id@a,b', '含逗号', '', 'select');
        $list = $builder->getKeyList();
        $this->assertSame('relation_id', $list[0]['field']);
        $this->assertSame('a,b', $list[0]['alias'], 'key 原样保留；禁止用逗号别名属使用约定（见 setTrigger doc）');
    }

    public function testKeyTwoAliasesOfSameFieldCoexist(): void
    {
        $builder = new FormItemBuilder();
        $builder->key('relation_id@modular', '版块', '', 'select');
        $builder->key('relation_id@notice', '公告', '', 'select');
        $list = $builder->getKeyList();
        $this->assertSame('relation_id', $list[0]['field']);
        $this->assertSame('relation_id', $list[1]['field']);
        $this->assertSame(['modular', 'notice'], array_column($list, 'alias'));
    }

    // ==================== B 层：_formatRadioTrigger ====================

    public function testFormatRadioTriggerPureAliasParticipants(): void
    {
        $edit = $this->makeEdit();
        $fieldKey = ['value' => 10];
        $trigger = [
            0 => ['value' => 10, 'show' => 'relation_id@modular', 'tpl' => ''],
            1 => ['value' => 11, 'show' => 'relation_id@notice', 'tpl' => ''],
        ];
        $tpl = '';
        $out = $this->invoke($edit, '_formatRadioTrigger', [$fieldKey, $trigger, &$tpl]);

        $modSel = '#' . $this->jqueryMd5('relation_id@modular');
        $noticeSel = '#' . $this->jqueryMd5('relation_id@notice');
        // value=10：modular 显示、notice 隐藏
        $this->assertSame($modSel, $out[0]['alias_show']);
        $this->assertSame($noticeSel, $out[0]['alias_hide']);
        // value=11：notice 显示、modular 隐藏
        $this->assertSame($noticeSel, $out[1]['alias_show']);
        $this->assertSame($modSel, $out[1]['alias_hide']);
        $this->assertSame(1, $out[0]['is_show']);
        $this->assertSame(0, $out[1]['is_show']);
    }

    public function testFormatRadioTriggerMixedAliasAndPlainFields(): void
    {
        $edit = $this->makeEdit();
        $fieldKey = ['value' => 0];
        $trigger = [
            0 => ['value' => 0, 'show' => 'title', 'tpl' => ''],
            1 => ['value' => 11, 'show' => 'relation_id@notice', 'tpl' => ''],
        ];
        $tpl = '';
        $out = $this->invoke($edit, '_formatRadioTrigger', [$fieldKey, $trigger, &$tpl]);

        // value=0：title 显示（普通字段，不进 alias_show）、notice 隐藏（别名，进 alias_hide）
        $this->assertSame('', $out[0]['alias_show']);
        $this->assertSame('#' . $this->jqueryMd5('relation_id@notice'), $out[0]['alias_hide']);
        // jquery_show 仍包含普通字段选择器（原功能不回归）
        $this->assertStringContainsString('#' . $this->jqueryMd5('title'), $out[0]['jquery_show']);
    }

    public function testFormatRadioTriggerDeduplicatesRepeatedParticipants(): void
    {
        $edit = $this->makeEdit();
        $fieldKey = ['value' => 1];
        // show 中重复出现同一别名两次
        $trigger = [
            0 => ['value' => 1, 'show' => 'relation_id@modular,relation_id@modular', 'tpl' => ''],
        ];
        $tpl = '';
        $out = $this->invoke($edit, '_formatRadioTrigger', [$fieldKey, $trigger, &$tpl]);
        $this->assertSame('#' . $this->jqueryMd5('relation_id@modular'), $out[0]['alias_show'],
            'array_unique 去重，选择器串只出现一次');
        $this->assertSame(1, substr_count($out[0]['alias_show'], '#'), '仅一个 #');
    }

    public function testFormatRadioTriggerNoAliasReturnsEmptyStrings(): void
    {
        $edit = $this->makeEdit();
        $fieldKey = ['value' => 0];
        $trigger = [
            0 => ['value' => 0, 'show' => 'title,content', 'tpl' => ''],
        ];
        $tpl = '';
        $out = $this->invoke($edit, '_formatRadioTrigger', [$fieldKey, $trigger, &$tpl]);
        $this->assertSame('', $out[0]['alias_show']);
        $this->assertSame('', $out[0]['alias_hide'], '无别名时空串，模板 notempty 守卫不输出 JS');
    }

    // ==================== C 层：_formatData jquery_id 别名收敛 ====================

    public function testFormatDataJqueryIdConvergesWithAliasTrigger(): void
    {
        $edit = $this->makeEdit();
        $fibRef = new \ReflectionProperty(Edit::class, 'formItemBuilderObj');
        $fib = new FormItemBuilder();
        $fib->key('relation_id@modular', '版块', '', 'select');
        $fib->key('relation_id@notice', '公告', '', 'select');
        $fibRef->setValue($edit, $fib);

        $dataRef = new \ReflectionProperty(Edit::class, '_data');
        $dataRef->setValue($edit, []);

        $this->invoke($edit, '_formatData');
        $list = $fib->getKeyList();
        $ids = array_column($list, 'jquery_id');
        $this->assertSame($this->jqueryMd5('relation_id@modular'), $ids[0]);
        $this->assertSame($this->jqueryMd5('relation_id@notice'), $ids[1]);
        $this->assertNotSame($ids[0], $ids[1], '同字段两别名容器 id 不同');
        $this->assertSame('relation_id', $list[0]['field'], 'jquery_id 混入别名但 field 不被改写');
    }

    public function testFormatDataNoAliasUsesOriginalPath(): void
    {
        $edit = $this->makeEdit();
        $fibRef = new \ReflectionProperty(Edit::class, 'formItemBuilderObj');
        $fib = new FormItemBuilder();
        $fib->key('title', '标题', '', 'text');
        $fibRef->setValue($edit, $fib);
        $dataRef = new \ReflectionProperty(Edit::class, '_data');
        $dataRef->setValue($edit, []);

        $this->invoke($edit, '_formatData');
        $list = $fib->getKeyList();
        $this->assertSame($this->jqueryMd5('title'), $list[0]['jquery_id'], '无别名走原 md5(field) 路径');
    }

    // ==================== D 层：模板 JS + 存量防漂移（源码契约） ====================

    public function testFormTemplateHasAliasNameRestoreBlocks(): void
    {
        $file = dirname(__DIR__) . '/src/tpl/_form.html';
        $this->assertFileExists($file);
        $src = file_get_contents($file);
        $this->assertStringContainsString('alias_show', $src, '模板读取 alias_show');
        $this->assertStringContainsString('alias_hide', $src, '模板读取 alias_hide');
        $this->assertStringContainsString('notempty', $src, 'notempty 守卫空串不输出 JS');
        $this->assertStringContainsString('lay-verify', $src, '隐藏别名控件剔除/恢复 lay-verify');
        $this->assertStringContainsString('name', $src, '隐藏别名控件剔除/恢复 name');
    }

    public function testSourceKeepsJqueryMd5BodyUnchanged(): void
    {
        $file = dirname(__DIR__) . '/src/Edit.php';
        $src = file_get_contents($file);
        $this->assertStringContainsString("md5(is_array(\$field) ? implode(',', \$field) : \$field)", $src,
            '_jquery_md5 本体未改，无别名输入逐字节不变');
        $this->assertStringContainsString("'trigger_' . md5(\$this->_namespace) . '_' . \$field", $src);
    }
}
