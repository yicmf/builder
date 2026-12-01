<?php

// +----------------------------------------------------------------------
// | builder keyClosure 拼音依赖替换单元测试
// +----------------------------------------------------------------------
// | 登记：agents/unit/2026-12-01_builder_keyClosure拼音依赖替换.md
// | 改动：FormItemBuilder::keyClosure() / View::keyClosure() 由 Overtrue\Pinyin\Pinyin::permalink()
// |     改用项目自带 yicmf\tools\ChinesePinyin，消除线上 Class not found（commit 6ceeb25）。
// | 覆盖：
// |  A FormItemBuilder::keyClosure() 真实调用，field = rtrim(transformWithoutTone($title,'_',false),'_')
// |  B View::keyClosure() 真实调用（5 参签名，含 $subtitle/$opt），field 生成逻辑一致
// |  C ChinesePinyin 6 标题逐字固化（纯中文 + 含英文差异如实固化）
// |  D 源码契约：src 与 vendor 镜像 keyClosure hunk 一致、无 new Pinyin() 残留
// +----------------------------------------------------------------------
// | 环境：用 backend phpunit 二进制跑本包 phpunit.xml；类经 backend vendor autoload 加载
// |      （镜像与源码 keyClosure hunk 已对齐，D 组断言钉住二者一致）。text() 桩见 bootstrap.php。
// +----------------------------------------------------------------------

namespace yicmf\builder\tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use yicmf\builder\edit\FormItemBuilder;
use yicmf\builder\View;
use yicmf\tools\ChinesePinyin;

class KeyClosurePinyinTest extends TestCase
{
    private const SRC_ROOT = __DIR__ . '/../src';
    // [Buddy 2026-12-01] 源码目录与两端 vendor 镜像的相对层级不同，按运行环境择一对照：
    //   源码目录 D:/www/builder/tests → ../src 是源码，对照 backend vendor 镜像；
    //   vendor 目录 */vendor/yicmf/builder/tests → ../src 是该端镜像，对照 backend vendor 镜像（含自身）。
    private const VENDOR_ROOT = 'D:/www/yunfuye_backend/vendor/yicmf/builder/src';

    // ==================== 基础设施 ====================

    private function makeFormItemBuilder(): FormItemBuilder
    {
        return new FormItemBuilder();
    }

    private function makeView(): View
    {
        $ref = new \ReflectionClass(View::class);
        return $ref->newInstanceWithoutConstructor();
    }

    private function invoke(object $object, string $method, array $args = [])
    {
        $ref = new \ReflectionMethod($object, $method);
        return $ref->invokeArgs($object, $args);
    }

    private function fieldFromKey(array $key): string
    {
        return (string)($key['field'] ?? '');
    }

    /**
     * [Buddy 2026-12-01] 新增：从 PHP 源码中按大括号配平提取指定方法的完整方法体，
     *   避免正则在方法内含 if/闭包时误截断或跨到下一个方法（CRM vendor 落后其它提交导致的方法间差异会误报）。
     */
    private function extractMethod(string $source, string $method): string
    {
        $pos = strpos($source, 'function ' . $method . '(');
        if (false === $pos) {
            return '';
        }
        $brace = strpos($source, '{', $pos);
        if (false === $brace) {
            return '';
        }
        $depth = 0;
        $len = strlen($source);
        for ($i = $brace; $i < $len; $i++) {
            if ('{' === $source[$i]) {
                $depth++;
            } elseif ('}' === $source[$i]) {
                $depth--;
                if (0 === $depth) {
                    return substr($source, $pos, $i - $pos + 1);
                }
            }
        }
        return '';
    }

    // ==================== A 层：FormItemBuilder::keyClosure() 实测 ====================

    public function testFormItemBuilderKeyClosureGeneratesPinyinField(): void
    {
        $builder = $this->makeFormItemBuilder();
        // [Buddy 2026-12-01] keyClosure($title, $closure, $tips)：field 须由 ChinesePinyin 生成，无尾随分隔符
        $builder->keyClosure('用户名', function () {}, '提示');
        $list = $builder->getKeyList();
        $this->assertCount(1, $list);
        $this->assertSame('yong_hu_ming', $this->fieldFromKey($list[0]));
    }

    public function testFormItemBuilderKeyClosureWithMixedTitle(): void
    {
        $builder = $this->makeFormItemBuilder();
        $builder->keyClosure('推广码', function () {});
        $list = $builder->getKeyList();
        $this->assertSame('tui_guang_ma', $this->fieldFromKey($list[0]));
    }

    // ==================== B 层：View::keyClosure() 实测（5 参签名） ====================

    public function testViewKeyClosureGeneratesPinyinField(): void
    {
        $view = $this->makeView();
        // [Buddy 2026-12-01] View::keyClosure($title,$closure,$subtitle='',$opt=[])：field 与 FormItemBuilder 一致
        $this->invoke($view, 'keyClosure', ['真实姓名', function () {}, '副标题', ['k' => 'v']]);
        $ref = new \ReflectionProperty(View::class, '_keyList');
        $list = $ref->getValue($view);
        $this->assertCount(1, $list);
        $this->assertSame('zhen_shi_xing_ming', (string)$list[0]['name'], 'View 的 field 落在 name 键');
        $this->assertSame('真实姓名', $list[0]['title'], 'text() 桩回传原标题');
        $this->assertSame('副标题', $list[0]['subtitle']);
        $this->assertSame(['k' => 'v'], $list[0]['opt']);
    }

    // ==================== C 层：ChinesePinyin 标题固化 ====================

    #[DataProvider('titleFieldProvider')]
    public function testChinesePinyinTitleMapping(string $title, string $expected): void
    {
        $pinyin = new ChinesePinyin();
        $this->assertSame($expected, rtrim($pinyin->transformWithoutTone($title, '_', false), '_'));
    }

    public static function titleFieldProvider(): array
    {
        return [
            '用户名' => ['用户名', 'yong_hu_ming'],
            '服务客服' => ['服务客服', 'fu_wu_ke_fu'],
            '真实姓名' => ['真实姓名', 'zhen_shi_xing_ming'],
            '推广码' => ['推广码', 'tui_guang_ma'],
            '含英文-App板块控制' => ['App板块控制', 'Appban_kuai_kong_zhi'],
            '含英文-POS等级' => ['POS等级', 'POSdeng_ji'],
            '空串标题' => ['', ''],
            '纯数字标题' => ['123', '123'],
        ];
    }

    // ==================== D 层：源码契约防漂移 ====================

    public function testKeyClosureSourceUsesChinesePinyinWithoutOvertrue(): void
    {
        foreach (['edit/FormItemBuilder.php', 'View.php'] as $rel) {
            $src = file_get_contents(self::SRC_ROOT . '/' . $rel);
            $this->assertNotFalse($src, '源码可读：' . $rel);
            $this->assertStringContainsString('new ChinesePinyin()', $src, $rel . ' 须用 ChinesePinyin');
            $this->assertStringContainsString("transformWithoutTone(\$title, '_', false)", $src, $rel . ' 须用 transformWithoutTone');
            $this->assertStringNotContainsString('new Pinyin()', $src, $rel . ' 不得残留 Overtrue Pinyin 实例化');
        }
    }

    public function testSourceAndVendorMirrorKeyClosureAligned(): void
    {
        // 源码与 vendor 镜像的 keyClosure 方法体须逐字一致，确保 backend phpunit 加载镜像时测的是同一实现
        foreach (['edit/FormItemBuilder.php', 'View.php'] as $rel) {
            $src = file_get_contents(self::SRC_ROOT . '/' . $rel);
            $vendor = file_get_contents(self::VENDOR_ROOT . '/' . $rel);
            $this->assertNotFalse($src, '源码可读：' . $rel);
            $this->assertNotFalse($vendor, 'vendor 镜像可读：' . $rel);
            $m1 = $this->extractMethod($src, 'keyClosure');
            $m2 = $this->extractMethod($vendor, 'keyClosure');
            $this->assertNotEmpty($m1, '源码 keyClosure 方法体可提取：' . $rel);
            $this->assertNotEmpty($m2, 'vendor 镜像 keyClosure 方法体可提取：' . $rel);
            $this->assertSame(trim($m1), trim($m2), '源码与 vendor 镜像 keyClosure 一致：' . $rel);
        }
    }
}
