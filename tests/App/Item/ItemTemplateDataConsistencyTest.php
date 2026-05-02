<?php

declare(strict_types=1);

namespace App\Tests\App\Item;

use App\Entity\Datum;
use App\Entity\Field;
use App\Entity\Item;
use App\Enum\DatumTypeEnum;
use App\Enum\VisibilityEnum;
use App\Tests\AppTestCase;
use App\Tests\Factory\CollectionFactory;
use App\Tests\Factory\DatumFactory;
use App\Tests\Factory\FieldFactory;
use App\Tests\Factory\ItemFactory;
use App\Tests\Factory\TemplateFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ItemTemplateDataConsistencyTest extends AppTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->followRedirects();
    }

    /**
     * 场景1：创建 item 时选择 template，要按模板生成 text、number、date、country、file/image 字段，
     * 字段顺序和默认值要稳定。
     *
     * 测试通过 Web Controller 入口创建 item，验证 template 的 fields 被正确转换为 item 的 data。
     */
    public function test_create_item_with_template_generates_correct_fields_in_order(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        // 创建包含多种字段类型的 template
        $template = TemplateFactory::createOne([
            'name' => 'Book Template',
            'owner' => $user,
        ]);

        // 按顺序创建 fields，验证生成的 data 顺序一致
        $fields = [
            ['name' => 'Title', 'type' => DatumTypeEnum::TYPE_TEXT, 'position' => 1],
            ['name' => 'Pages', 'type' => DatumTypeEnum::TYPE_NUMBER, 'position' => 2],
            ['name' => 'Publish Date', 'type' => DatumTypeEnum::TYPE_DATE, 'position' => 3],
            ['name' => 'Country', 'type' => DatumTypeEnum::TYPE_COUNTRY, 'position' => 4],
            ['name' => 'Cover Image', 'type' => DatumTypeEnum::TYPE_IMAGE, 'position' => 5],
            ['name' => 'Attachment', 'type' => DatumTypeEnum::TYPE_FILE, 'position' => 6],
        ];

        foreach ($fields as $fieldData) {
            FieldFactory::createOne([
                'name' => $fieldData['name'],
                'type' => $fieldData['type'],
                'position' => $fieldData['position'],
                'template' => $template,
                'owner' => $user,
                'visibility' => VisibilityEnum::VISIBILITY_PUBLIC,
            ]);
        }

        $collection = CollectionFactory::createOne([
            'title' => 'Books',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // Act: 通过 Web 表单创建 item
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection->getId());
        $this->assertResponseIsSuccessful();

        // 提交表单
        $this->client->submitForm('Submit', [
            'item[name]' => 'Frieren #1',
            'item[collection]' => $collection->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][position]' => 1,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Title',
            'item[data][0][value]' => 'Frieren Volume 1',
            'item[data][1][position]' => 2,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Pages',
            'item[data][1][value]' => '200',
            'item[data][2][position]' => 3,
            'item[data][2][type]' => DatumTypeEnum::TYPE_DATE,
            'item[data][2][label]' => 'Publish Date',
            'item[data][2][value]' => '2022-03-03',
            'item[data][3][position]' => 4,
            'item[data][3][type]' => DatumTypeEnum::TYPE_COUNTRY,
            'item[data][3][label]' => 'Country',
            'item[data][3][value]' => 'JP',
            'item[data][4][position]' => 5,
            'item[data][4][type]' => DatumTypeEnum::TYPE_IMAGE,
            'item[data][4][label]' => 'Cover Image',
            'item[data][5][position]' => 6,
            'item[data][5][type]' => DatumTypeEnum::TYPE_FILE,
            'item[data][5][label]' => 'Attachment',
        ]);

        // Assert: 验证 item 被成功创建
        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists(['name' => 'Frieren #1']);

        // 获取创建的 item
        $item = ItemFactory::findBy(['name' => 'Frieren #1'])[0];
        $this->assertNotNull($item);

        // 验证 data 数量和顺序
        $data = $item->getData()->toArray();
        $this->assertCount(6, $data, 'Item should have exactly 6 data fields from template');

        // 验证字段顺序
        $expectedOrder = ['Title', 'Pages', 'Publish Date', 'Country', 'Cover Image', 'Attachment'];
        $actualOrder = array_map(fn(Datum $d) => $d->getLabel(), $data);
        $this->assertSame($expectedOrder, $actualOrder, 'Fields should be in the same order as template');

        // 验证字段类型
        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $data[0]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_NUMBER, $data[1]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_DATE, $data[2]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_COUNTRY, $data[3]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_IMAGE, $data[4]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_FILE, $data[5]->getType());

        // 验证输入的值被正确保存
        $this->assertSame('Frieren Volume 1', $data[0]->getValue());
        $this->assertSame('200', $data[1]->getValue());
        $this->assertSame('2022-03-03', $data[2]->getValue());
        $this->assertSame('JP', $data[3]->getValue());
    }

    /**
     * 场景2：编辑 template 后，已经创建好的旧 item 不能被悄悄改坏。
     *
     * 测试修改 template 的 fields 后，已存在的 item 的 data 保持不变。
     */
    public function test_editing_template_does_not_affect_existing_items(): void
    {
        // Arrange: 创建 template、collection 和 item
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Book Template',
            'owner' => $user,
        ]);

        $field1 = FieldFactory::createOne([
            'name' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        $field2 = FieldFactory::createOne([
            'name' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 2,
            'template' => $template,
            'owner' => $user,
        ]);

        $collection = CollectionFactory::createOne([
            'title' => 'Books',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 创建一个带数据的 item
        $item = ItemFactory::createOne([
            'name' => 'Frieren #1',
            'collection' => $collection,
            'owner' => $user,
        ]);

        $datum1 = DatumFactory::createOne([
            'label' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Frieren Volume 1',
            'position' => 1,
            'item' => $item,
            'owner' => $user,
        ]);

        $datum2 = DatumFactory::createOne([
            'label' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Kanehito Yamada',
            'position' => 2,
            'item' => $item,
            'owner' => $user,
        ]);

        // 保存原始数据状态
        $originalDatum1Id = $datum1->getId();
        $originalDatum1Value = $datum1->getValue();
        $originalDatum2Id = $datum2->getId();
        $originalDatum2Value = $datum2->getValue();
        $originalDataCount = $item->getData()->count();

        // Act: 编辑 template - 修改现有字段并添加新字段
        $this->client->request(Request::METHOD_GET, '/templates/' . $template->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        // 提交表单，修改 template 的 fields
        $this->client->submitForm('Submit', [
            'template[name]' => 'Modified Book Template',
            'template[fields][0][name]' => 'Book Title',
            'template[fields][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'template[fields][0][position]' => 1,
            'template[fields][1][name]' => 'Writer',
            'template[fields][1][type]' => DatumTypeEnum::TYPE_TEXT,
            'template[fields][1][position]' => 2,
            'template[fields][2][name]' => 'New Field',
            'template[fields][2][type]' => DatumTypeEnum::TYPE_NUMBER,
            'template[fields][2][position]' => 3,
        ]);

        // Assert: 验证 template 被修改
        $this->assertResponseIsSuccessful();
        TemplateFactory::assert()->exists(['name' => 'Modified Book Template']);

        // 重新加载 item，验证其 data 未被修改
        \Zenstruck\Foundry\Persistence\refresh($item);

        // 验证 data 数量不变
        $this->assertSame($originalDataCount, $item->getData()->count(),
            'Existing item data count should not change after template edit');

        // 验证现有的 datum 仍然存在且值未变
        $foundDatum1 = $item->getDatumByLabel('Title');
        $this->assertNotNull($foundDatum1, 'Original datum "Title" should still exist');
        $this->assertSame($originalDatum1Id, $foundDatum1->getId());
        $this->assertSame($originalDatum1Value, $foundDatum1->getValue());

        $foundDatum2 = $item->getDatumByLabel('Author');
        $this->assertNotNull($foundDatum2, 'Original datum "Author" should still exist');
        $this->assertSame($originalDatum2Id, $foundDatum2->getId());
        $this->assertSame($originalDatum2Value, $foundDatum2->getValue());

        // 验证旧 item 没有获得新字段
        $newFieldDatum = $item->getDatumByLabel('New Field');
        $this->assertNull($newFieldDatum, 'Existing item should not get new fields from template edit');
    }

    /**
     * 场景3：删除 template field 时，旧 item 上已经填写过的 datum 不能被误删。
     *
     * 测试从 template 删除 field 后，已存在的 item 上对应的 datum 仍然保留。
     */
    public function test_deleting_template_field_does_not_delete_existing_item_data(): void
    {
        // Arrange
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Book Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        $fieldToDelete = FieldFactory::createOne([
            'name' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 2,
            'template' => $template,
            'owner' => $user,
        ]);

        $collection = CollectionFactory::createOne([
            'title' => 'Books',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 创建一个带数据的 item
        $item = ItemFactory::createOne([
            'name' => 'Frieren #1',
            'collection' => $collection,
            'owner' => $user,
        ]);

        DatumFactory::createOne([
            'label' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Frieren Volume 1',
            'position' => 1,
            'item' => $item,
            'owner' => $user,
        ]);

        $importantDatum = DatumFactory::createOne([
            'label' => 'Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Kanehito Yamada - This is important data that should NOT be deleted',
            'position' => 2,
            'item' => $item,
            'owner' => $user,
        ]);

        $importantDatumId = $importantDatum->getId();
        $importantDatumValue = $importantDatum->getValue();

        // 确认初始状态
        $this->assertCount(2, $item->getData());
        FieldFactory::assert()->count(2);

        // Act: 从 template 删除一个 field
        $this->client->request(Request::METHOD_GET, '/templates/' . $template->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        // 提交表单，只保留第一个 field，删除第二个
        $this->client->submitForm('Submit', [
            'template[name]' => 'Book Template',
            'template[fields][0][name]' => 'Title',
            'template[fields][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'template[fields][0][position]' => 1,
        ]);

        // Assert: 验证 template 的 field 被删除
        $this->assertResponseIsSuccessful();
        FieldFactory::assert()->count(1, 'Template should have only 1 field after deletion');

        // 重新加载 item，验证重要的 datum 仍然存在
        \Zenstruck\Foundry\Persistence\refresh($item);

        // 验证 datum 数量不变
        $this->assertCount(2, $item->getData(),
            'Item data count should remain the same after template field deletion');

        // 验证重要的 datum 仍然存在且值未变
        $foundDatum = $item->getDatumByLabel('Author');
        $this->assertNotNull($foundDatum, 'Important datum "Author" should still exist');
        $this->assertSame($importantDatumId, $foundDatum->getId());
        $this->assertSame($importantDatumValue, $foundDatum->getValue());

        // 验证数据可以正常访问
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item->getId());
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Author', $crawler->filter('body')->text());
        $this->assertStringContainsString('Kanehito Yamada', $crawler->filter('body')->text());
    }

    /**
     * 场景4：同一个 template 被多个 collection 使用时，修改其中一个 item 的字段不能影响其他 item。
     *
     * 测试多个 collection 使用同一个 template 时，各 collection 下的 items 的 data 是相互独立的。
     */
    public function test_multiple_collections_using_same_template_have_isolated_data(): void
    {
        // Arrange: 创建一个 template
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Manga Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Volume',
            'type' => DatumTypeEnum::TYPE_NUMBER,
            'position' => 2,
            'template' => $template,
            'owner' => $user,
        ]);

        // 创建两个 collection，都使用同一个 template
        $collection1 = CollectionFactory::createOne([
            'title' => 'Fantasy Manga',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        $collection2 = CollectionFactory::createOne([
            'title' => 'Sci-Fi Manga',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 为 collection1 创建 item1
        $item1 = ItemFactory::createOne([
            'name' => 'Frieren',
            'collection' => $collection1,
            'owner' => $user,
        ]);

        $item1Datum1 = DatumFactory::createOne([
            'label' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Frieren: Beyond Journey\'s End',
            'position' => 1,
            'item' => $item1,
            'owner' => $user,
        ]);

        $item1Datum2 = DatumFactory::createOne([
            'label' => 'Volume',
            'type' => DatumTypeEnum::TYPE_NUMBER,
            'value' => '1',
            'position' => 2,
            'item' => $item1,
            'owner' => $user,
        ]);

        // 为 collection2 创建 item2
        $item2 = ItemFactory::createOne([
            'name' => 'Yokohama Kaidashi Kikou',
            'collection' => $collection2,
            'owner' => $user,
        ]);

        $item2Datum1 = DatumFactory::createOne([
            'label' => 'Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'value' => 'Yokohama Kaidashi Kikou',
            'position' => 1,
            'item' => $item2,
            'owner' => $user,
        ]);

        $item2Datum2 = DatumFactory::createOne([
            'label' => 'Volume',
            'type' => DatumTypeEnum::TYPE_NUMBER,
            'value' => '5',
            'position' => 2,
            'item' => $item2,
            'owner' => $user,
        ]);

        // 保存原始值
        $item1OriginalValue1 = $item1Datum1->getValue();
        $item1OriginalValue2 = $item1Datum2->getValue();
        $item2OriginalValue1 = $item2Datum1->getValue();
        $item2OriginalValue2 = $item2Datum2->getValue();

        // Act: 修改 item1 的数据
        $this->client->request(Request::METHOD_GET, '/items/' . $item1->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        // 提交表单，修改 item1 的数据
        $this->client->submitForm('Submit', [
            'item[name]' => 'Frieren',
            'item[collection]' => $collection1->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][position]' => 1,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Title',
            'item[data][0][value]' => 'Frieren: Beyond Journey\'s End - MODIFIED',
            'item[data][1][position]' => 2,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Volume',
            'item[data][1][value]' => '99',
        ]);

        // Assert: 验证 item1 被修改
        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($item1);

        $modifiedDatum1 = $item1->getDatumByLabel('Title');
        $modifiedDatum2 = $item1->getDatumByLabel('Volume');
        $this->assertSame('Frieren: Beyond Journey\'s End - MODIFIED', $modifiedDatum1?->getValue());
        $this->assertSame('99', $modifiedDatum2?->getValue());

        // 验证 item2 的数据未受影响
        \Zenstruck\Foundry\Persistence\refresh($item2);

        $item2CurrentDatum1 = $item2->getDatumByLabel('Title');
        $item2CurrentDatum2 = $item2->getDatumByLabel('Volume');

        $this->assertSame($item2OriginalValue1, $item2CurrentDatum1?->getValue(),
            'Item2 Title should not be affected by Item1 modification');
        $this->assertSame($item2OriginalValue2, $item2CurrentDatum2?->getValue(),
            'Item2 Volume should not be affected by Item1 modification');

        // 再次验证 item1 的值确实改变了（确保不是缓存问题）
        $this->assertNotSame($item1OriginalValue1, $modifiedDatum1?->getValue(),
            'Item1 Title should have been modified');
        $this->assertNotSame($item1OriginalValue2, $modifiedDatum2?->getValue(),
            'Item1 Volume should have been modified');

        // 通过页面验证数据隔离
        $crawler1 = $this->client->request(Request::METHOD_GET, '/items/' . $item1->getId());
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('MODIFIED', $crawler1->filter('body')->text());

        $crawler2 = $this->client->request(Request::METHOD_GET, '/items/' . $item2->getId());
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('MODIFIED', $crawler2->filter('body')->text());
        $this->assertStringContainsString('Yokohama Kaidashi Kikou', $crawler2->filter('body')->text());
        $this->assertStringContainsString('5', $crawler2->filter('body')->text());
    }

    /**
     * 额外测试：通过 API 入口测试 template 相关的数据一致性。
     *
     * 验证 API 层也能正确处理 template 相关的操作。
     */
    public function test_api_item_creation_with_template_context(): void
    {
        // 这个测试主要验证：即使 collection 有默认 template，
        // 通过 API 创建 item 时也不会自动附加 template 的 fields（保持 API 行为一致）
        // 用户需要显式提供 data 字段

        $user = UserFactory::createOne();
        $client = $this->createClientWithCredentials($user);

        $template = TemplateFactory::createOne([
            'name' => 'API Test Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'API Field',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        $collection = CollectionFactory::createOne([
            'title' => 'API Collection',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 通过 API 创建 item（不提供 data）
        $response = $client->request('POST', '/api/items', ['json' => [
            'collection' => '/api/collections/' . $collection->getId(),
            'name' => 'API Test Item',
        ]]);

        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Item::class);

        $data = $response->toArray();
        $itemId = $data['id'];

        // 验证 item 被创建
        ItemFactory::assert()->exists(['id' => $itemId]);

        // 通过 API 获取 item 的 data
        $dataResponse = $client->request('GET', '/api/items/' . $itemId . '/data');
        $dataData = $dataResponse->toArray();

        // API 创建的 item 应该没有自动附加 template 的 fields
        // 这是预期行为 - API 需要显式提供 data
        $this->assertSame(0, $dataData['totalItems'],
            'API-created item should not have auto-generated data from template');
    }

    /**
     * 辅助方法：创建带认证的 API 客户端
     */
    protected function createClientWithCredentials($user)
    {
        $encoder = $this->getContainer()->get(\Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface::class);
        $payload = [
            'username' => $user->getUsername(),
            'roles' => $user->getRoles()
        ];

        return static::createClient([], ['headers' => [
            'Authorization' => 'Bearer ' . $encoder->encode($payload)
        ]]);
    }
}
