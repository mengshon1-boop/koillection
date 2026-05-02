<?php

declare(strict_types=1);

namespace App\Tests\App\Item;

use App\Entity\Datum;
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
     * 真实流程：
     * 1. GET /items/add?collection=xxx (Controller 根据 collection 的 itemsDefaultTemplate 自动生成 data)
     * 2. 验证页面上有正确的 .datum 元素
     * 3. 提交表单，填写用户值（包括上传真实的图片和文件）
     * 4. 验证 data 按正确的顺序和类型保存
     * 5. 验证上传的文件确实保存，路径正确，页面能显示
     */
    public function test_create_item_with_collection_default_template_auto_generates_fields_with_file_upload(): void
    {
        // Arrange: 创建用户、template（带各种类型的 fields）、collection
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Book Template',
            'owner' => $user,
        ]);

        $expectedFields = [
            ['name' => 'Title', 'type' => DatumTypeEnum::TYPE_TEXT, 'position' => 1],
            ['name' => 'Pages', 'type' => DatumTypeEnum::TYPE_NUMBER, 'position' => 2],
            ['name' => 'Publish Date', 'type' => DatumTypeEnum::TYPE_DATE, 'position' => 3],
            ['name' => 'Country', 'type' => DatumTypeEnum::TYPE_COUNTRY, 'position' => 4],
            ['name' => 'Cover Image', 'type' => DatumTypeEnum::TYPE_IMAGE, 'position' => 5],
            ['name' => 'Attachment', 'type' => DatumTypeEnum::TYPE_FILE, 'position' => 6],
        ];

        foreach ($expectedFields as $fieldData) {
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
            'title' => 'Books Collection',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // Act 1: GET /items/add - 此时 Controller 会自动根据 template 生成 data
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection->getId());

        // Assert 1: 验证页面加载成功，且有正确数量的 .datum 元素
        $this->assertResponseIsSuccessful();
        $this->assertCount(6, $crawler->filter('.datum'), 'GET request should auto-generate 6 datum fields from template');

        // 验证表单中的 data 字段顺序和类型
        $form = $crawler->selectButton('Submit')->form();
        $this->assertArrayHasKey('item[data][0][type]', $form->getValues(), 'Form should have data[0][type]');
        $this->assertArrayHasKey('item[data][5][type]', $form->getValues(), 'Form should have data[5][type]');

        // 创建测试文件（用于上传）
        $testImageFile = $this->createFile('png');
        $testTextFile = $this->createFile('txt');

        // Act 2: 提交表单，填写用户值（包括上传文件）
        $this->client->submit($form, [
            'item[name]' => 'Frieren: Beyond Journey\'s End Vol.1',
            'item[collection]' => $collection->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Title',
            'item[data][0][value]' => 'Frieren: Beyond Journey\'s End',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Pages',
            'item[data][1][value]' => '200',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][2][type]' => DatumTypeEnum::TYPE_DATE,
            'item[data][2][label]' => 'Publish Date',
            'item[data][2][value]' => '2022-03-03',
            'item[data][2][position]' => 3,
            'item[data][2][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][3][type]' => DatumTypeEnum::TYPE_COUNTRY,
            'item[data][3][label]' => 'Country',
            'item[data][3][value]' => 'JP',
            'item[data][3][position]' => 4,
            'item[data][3][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][4][type]' => DatumTypeEnum::TYPE_IMAGE,
            'item[data][4][label]' => 'Cover Image',
            'item[data][4][position]' => 5,
            'item[data][4][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][5][type]' => DatumTypeEnum::TYPE_FILE,
            'item[data][5][label]' => 'Attachment',
            'item[data][5][position]' => 6,
            'item[data][5][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ], [
            'item[data][4][fileImage]' => $testImageFile,
            'item[data][5][fileFile]' => $testTextFile,
        ]);

        // Assert 2: 验证 item 被成功创建
        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists([
            'name' => 'Frieren: Beyond Journey\'s End Vol.1',
            'collection' => $collection->getId(),
        ]);

        // 获取创建的 item
        $items = ItemFactory::findBy(['name' => 'Frieren: Beyond Journey\'s End Vol.1']);
        $this->assertCount(1, $items);
        $item = $items[0];

        // 验证 data 数量
        $data = $item->getData()->toArray();
        $this->assertCount(6, $data, 'Item should have exactly 6 data fields');

        // 验证字段顺序（按 position 排序）
        $expectedOrder = ['Title', 'Pages', 'Publish Date', 'Country', 'Cover Image', 'Attachment'];
        $actualOrder = array_map(fn(Datum $d) => $d->getLabel(), $data);
        $this->assertSame($expectedOrder, $actualOrder, 'Fields should be in the same order as template fields by position');

        // 验证字段类型
        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $data[0]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_NUMBER, $data[1]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_DATE, $data[2]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_COUNTRY, $data[3]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_IMAGE, $data[4]->getType());
        $this->assertSame(DatumTypeEnum::TYPE_FILE, $data[5]->getType());

        // 验证用户填写的值被正确保存
        $this->assertSame('Frieren: Beyond Journey\'s End', $data[0]->getValue());
        $this->assertSame('200', $data[1]->getValue());
        $this->assertSame('2022-03-03', $data[2]->getValue());
        $this->assertSame('JP', $data[3]->getValue());

        // 验证上传的文件确实保存了
        $imageDatum = $data[4];
        $fileDatum = $data[5];

        // 验证 image 字段有正确的路径
        $this->assertNotNull($imageDatum->getImage(), 'Image datum should have image path');
        $this->assertNotEmpty($imageDatum->getImage(), 'Image path should not be empty');
        $this->assertFileExists($imageDatum->getImage(), 'Image file should exist on disk');

        // 验证 file 字段有正确的路径
        $this->assertNotNull($fileDatum->getFile(), 'File datum should have file path');
        $this->assertNotEmpty($fileDatum->getFile(), 'File path should not be empty');
        $this->assertFileExists($fileDatum->getFile(), 'File should exist on disk');

        // 验证 position 值
        $this->assertSame(1, $data[0]->getPosition());
        $this->assertSame(2, $data[1]->getPosition());
        $this->assertSame(3, $data[2]->getPosition());
        $this->assertSame(4, $data[3]->getPosition());
        $this->assertSame(5, $data[4]->getPosition());
        $this->assertSame(6, $data[5]->getPosition());

        // 通过页面验证数据正确显示
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item->getId());
        $this->assertResponseIsSuccessful();

        // 验证文本字段显示
        $bodyText = $crawler->filter('body')->text();
        $this->assertStringContainsString('Frieren: Beyond Journey\'s End', $bodyText);
        $this->assertStringContainsString('200', $bodyText);
        $this->assertStringContainsString('JP', $bodyText);

        // 验证 image 字段有 img 标签
        $this->assertCount(1, $crawler->filter('.datum[data-type="image"] img'), 'Image field should have an img tag');

        // 验证 file 字段有链接或显示
        $this->assertCount(1, $crawler->filter('.datum[data-type="file"]'), 'File field should exist');
    }

    /**
     * 场景2：编辑 template 后，已经创建好的旧 item 不能被悄悄改坏。
     *
     * 真实流程：
     * 1. 创建 template 带 fields
     * 2. 创建 collection 关联 template
     * 3. 通过真实 item 创建流程创建 item（从 template 生成 data）
     * 4. 通过 /templates/{id}/edit 编辑 template（修改 fields）
     * 5. 验证旧 item 的 data 保持不变
     */
    public function test_editing_template_fields_does_not_affect_existing_item_data(): void
    {
        // Arrange: 创建用户、template、collection、item
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Original Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Original Title',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Original Author',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 2,
            'template' => $template,
            'owner' => $user,
        ]);

        $collection = CollectionFactory::createOne([
            'title' => 'Test Collection',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 通过真实流程创建 item：GET -> 自动生成 data -> 提交
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection->getId());
        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.datum'));

        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'item[name]' => 'Important Item',
            'item[collection]' => $collection->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Original Title',
            'item[data][0][value]' => 'This is very important data - DO NOT MODIFY',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][1][label]' => 'Original Author',
            'item[data][1][value]' => 'John Doe - Also important',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists(['name' => 'Important Item']);

        // 获取创建的 item 及其 data，保存原始状态
        $items = ItemFactory::findBy(['name' => 'Important Item']);
        $item = $items[0];
        $originalData = $item->getData()->toArray();
        $this->assertCount(2, $originalData);

        $originalDatum0Id = $originalData[0]->getId();
        $originalDatum0Label = $originalData[0]->getLabel();
        $originalDatum0Value = $originalData[0]->getValue();
        $originalDatum1Id = $originalData[1]->getId();
        $originalDatum1Label = $originalData[1]->getLabel();
        $originalDatum1Value = $originalData[1]->getValue();

        // Act: 通过真实的 template edit 入口修改 template
        // GET template edit 页面
        $crawler = $this->client->request(Request::METHOD_GET, '/templates/' . $template->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        // 提交修改：修改现有 fields 的名称，并添加一个新 field
        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'template[name]' => 'Modified Template Name',
            'template[fields][0][name]' => 'MODIFIED Title Name',
            'template[fields][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'template[fields][0][position]' => 1,
            'template[fields][1][name]' => 'MODIFIED Author Name',
            'template[fields][1][type]' => DatumTypeEnum::TYPE_TEXTAREA,
            'template[fields][1][position]' => 2,
            'template[fields][2][name]' => 'NEW Field',
            'template[fields][2][type]' => DatumTypeEnum::TYPE_NUMBER,
            'template[fields][2][position]' => 3,
        ]);

        // Assert: 验证 template 被修改
        $this->assertResponseIsSuccessful();
        TemplateFactory::assert()->exists(['name' => 'Modified Template Name']);

        // 刷新 template，验证 fields 被修改
        \Zenstruck\Foundry\Persistence\refresh($template);
        $fields = $template->getFields()->toArray();
        $this->assertCount(3, $fields, 'Template should now have 3 fields');
        $this->assertSame('MODIFIED Title Name', $fields[0]->getName());
        $this->assertSame('MODIFIED Author Name', $fields[1]->getName());
        $this->assertSame('NEW Field', $fields[2]->getName());

        // 关键验证：刷新 item，验证其 data 没有被修改
        \Zenstruck\Foundry\Persistence\refresh($item);
        $currentData = $item->getData()->toArray();

        // 验证 data 数量不变（没有自动添加新的 field）
        $this->assertCount(2, $currentData, 'Existing item should still have only 2 data fields, not auto-updated with new template field');

        // 验证第一个 datum 没有被修改
        $datum0 = $item->getDatumByLabel('Original Title');
        $this->assertNotNull($datum0, 'Datum with original label "Original Title" should still exist');
        $this->assertSame($originalDatum0Id, $datum0->getId());
        $this->assertSame('Original Title', $datum0->getLabel(), 'Datum label should NOT be modified when template field is renamed');
        $this->assertSame('This is very important data - DO NOT MODIFY', $datum0->getValue(), 'Datum value should NOT be modified');
        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $datum0->getType(), 'Datum type should NOT be modified');

        // 验证第二个 datum 没有被修改
        $datum1 = $item->getDatumByLabel('Original Author');
        $this->assertNotNull($datum1, 'Datum with original label "Original Author" should still exist');
        $this->assertSame($originalDatum1Id, $datum1->getId());
        $this->assertSame('Original Author', $datum1->getLabel(), 'Datum label should NOT be modified');
        $this->assertSame('John Doe - Also important', $datum1->getValue(), 'Datum value should NOT be modified');
        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $datum1->getType(), 'Datum type should NOT be modified to textarea');

        // 验证旧 item 没有获得新的 field
        $newFieldDatum = $item->getDatumByLabel('NEW Field');
        $this->assertNull($newFieldDatum, 'Existing item should NOT get the new template field automatically');

        // 通过页面验证旧数据仍然存在
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item->getId());
        $this->assertResponseIsSuccessful();
        $bodyText = $crawler->filter('body')->text();
        $this->assertStringContainsString('This is very important data - DO NOT MODIFY', $bodyText);
        $this->assertStringContainsString('John Doe - Also important', $bodyText);
        $this->assertStringContainsString('Original Title', $bodyText);
        $this->assertStringContainsString('Original Author', $bodyText);
    }

    /**
     * 场景3：删除 template field 时，旧 item 上已经填写过的 datum 不能被误删。
     *
     * 真实流程：
     * 1. 创建 template 带多个 fields
     * 2. 创建 collection 关联 template
     * 3. 创建 item 带 data
     * 4. 通过 template edit 表单删除一个 field（提交时不包含该 field）
     * 5. 验证旧 item 上对应的 datum 仍然存在且值不变
     */
    public function test_deleting_template_field_does_not_delete_existing_item_datum(): void
    {
        // Arrange: 创建用户、template（3个 fields）、collection、item
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $template = TemplateFactory::createOne([
            'name' => 'Template with 3 fields',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Field A - Keep',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $template,
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Field B - Will Be Deleted From Template',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 2,
            'template' => $template,
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Field C - Keep',
            'type' => DatumTypeEnum::TYPE_NUMBER,
            'position' => 3,
            'template' => $template,
            'owner' => $user,
        ]);

        $collection = CollectionFactory::createOne([
            'title' => 'Test Collection',
            'itemsDefaultTemplate' => $template,
            'owner' => $user,
        ]);

        // 通过真实流程创建 item
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection->getId());
        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $crawler->filter('.datum'));

        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'item[name]' => 'Item With Important Data',
            'item[collection]' => $collection->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Field A - Keep',
            'item[data][0][value]' => 'Value A - Keep this',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][1][label]' => 'Field B - Will Be Deleted From Template',
            'item[data][1][value]' => 'CRITICAL: This value MUST NOT be deleted!',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][2][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][2][label]' => 'Field C - Keep',
            'item[data][2][value]' => '999',
            'item[data][2][position]' => 3,
            'item[data][2][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists(['name' => 'Item With Important Data']);

        // 获取 item 并保存原始数据
        $items = ItemFactory::findBy(['name' => 'Item With Important Data']);
        $item = $items[0];
        $this->assertCount(3, $item->getData());

        $importantDatum = $item->getDatumByLabel('Field B - Will Be Deleted From Template');
        $this->assertNotNull($importantDatum);
        $importantDatumId = $importantDatum->getId();
        $importantDatumValue = $importantDatum->getValue();
        $this->assertSame('CRITICAL: This value MUST NOT be deleted!', $importantDatumValue);

        // Act: 通过 template edit 页面删除 field B
        // GET template edit 页面
        $crawler = $this->client->request(Request::METHOD_GET, '/templates/' . $template->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        // 提交表单时只保留 field A 和 field C，不包含 field B
        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'template[name]' => 'Template with 2 fields',
            'template[fields][0][name]' => 'Field A - Keep',
            'template[fields][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'template[fields][0][position]' => 1,
            'template[fields][1][name]' => 'Field C - Keep',
            'template[fields][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'template[fields][1][position]' => 2,
        ]);

        // Assert: 验证 template 现在只有 2 个 fields
        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($template);
        $fields = $template->getFields()->toArray();
        $this->assertCount(2, $fields, 'Template should now have only 2 fields');

        // 关键验证：刷新 item，验证重要的 datum 没有被删除
        \Zenstruck\Foundry\Persistence\refresh($item);

        // 验证 item 仍然有 3 个 data
        $this->assertCount(3, $item->getData(), 'Item should still have all 3 data fields even after template field deletion');

        // 验证"被删除的"field 对应的 datum 仍然存在且值不变
        $stillExistsDatum = $item->getDatumByLabel('Field B - Will Be Deleted From Template');
        $this->assertNotNull($stillExistsDatum, 'Datum should NOT be deleted when corresponding template field is removed');
        $this->assertSame($importantDatumId, $stillExistsDatum->getId(), 'Datum ID should remain the same');
        $this->assertSame('CRITICAL: This value MUST NOT be deleted!', $stillExistsDatum->getValue(), 'Datum value should NOT be deleted');

        // 验证其他 data 也没有被影响
        $datumA = $item->getDatumByLabel('Field A - Keep');
        $this->assertNotNull($datumA);
        $this->assertSame('Value A - Keep this', $datumA->getValue());

        $datumC = $item->getDatumByLabel('Field C - Keep');
        $this->assertNotNull($datumC);
        $this->assertSame('999', $datumC->getValue());

        // 通过页面验证所有数据仍然存在
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item->getId());
        $this->assertResponseIsSuccessful();
        $bodyText = $crawler->filter('body')->text();
        $this->assertStringContainsString('Field A - Keep', $bodyText);
        $this->assertStringContainsString('Value A - Keep this', $bodyText);
        $this->assertStringContainsString('Field B - Will Be Deleted From Template', $bodyText);
        $this->assertStringContainsString('CRITICAL: This value MUST NOT be deleted!', $bodyText);
        $this->assertStringContainsString('Field C - Keep', $bodyText);
        $this->assertStringContainsString('999', $bodyText);
    }

    /**
     * 场景4：同一个 template 被多个 collection 使用时，修改其中一个 item 的字段不能影响其他 item。
     *
     * 真实流程：
     * 1. 创建一个 template
     * 2. 创建两个 collection，都使用同一个 template
     * 3. 为每个 collection 创建 item
     * 4. 修改第一个 item 的 data
     * 5. 验证第二个 item 的 data 没有被影响
     */
    public function test_multiple_collections_using_same_template_have_isolated_data(): void
    {
        // Arrange: 创建用户、一个 template
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $sharedTemplate = TemplateFactory::createOne([
            'name' => 'Shared Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Shared Field 1',
            'type' => DatumTypeEnum::TYPE_TEXT,
            'position' => 1,
            'template' => $sharedTemplate,
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Shared Field 2',
            'type' => DatumTypeEnum::TYPE_NUMBER,
            'position' => 2,
            'template' => $sharedTemplate,
            'owner' => $user,
        ]);

        // 创建两个 collection，都使用同一个 template
        $collection1 = CollectionFactory::createOne([
            'title' => 'Collection Alpha',
            'itemsDefaultTemplate' => $sharedTemplate,
            'owner' => $user,
        ]);

        $collection2 = CollectionFactory::createOne([
            'title' => 'Collection Beta',
            'itemsDefaultTemplate' => $sharedTemplate,
            'owner' => $user,
        ]);

        // 为 collection1 创建 item1
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection1->getId());
        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.datum'));

        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'item[name]' => 'Item from Collection Alpha',
            'item[collection]' => $collection1->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Shared Field 1',
            'item[data][0][value]' => 'Alpha Value 1',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Shared Field 2',
            'item[data][1][value]' => '100',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists(['name' => 'Item from Collection Alpha']);

        // 为 collection2 创建 item2
        $crawler = $this->client->request(Request::METHOD_GET, '/items/add?collection=' . $collection2->getId());
        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('.datum'));

        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'item[name]' => 'Item from Collection Beta',
            'item[collection]' => $collection2->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Shared Field 1',
            'item[data][0][value]' => 'Beta Value 1',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Shared Field 2',
            'item[data][1][value]' => '200',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        $this->assertResponseIsSuccessful();
        ItemFactory::assert()->exists(['name' => 'Item from Collection Beta']);

        // 获取两个 items
        $item1 = ItemFactory::findBy(['name' => 'Item from Collection Alpha'])[0];
        $item2 = ItemFactory::findBy(['name' => 'Item from Collection Beta'])[0];

        // 验证初始值
        $this->assertSame('Alpha Value 1', $item1->getDatumByLabel('Shared Field 1')?->getValue());
        $this->assertSame('100', $item1->getDatumByLabel('Shared Field 2')?->getValue());
        $this->assertSame('Beta Value 1', $item2->getDatumByLabel('Shared Field 1')?->getValue());
        $this->assertSame('200', $item2->getDatumByLabel('Shared Field 2')?->getValue());

        // Act: 修改 item1 的数据
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item1->getId() . '/edit');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Submit')->form();
        $this->client->submit($form, [
            'item[name]' => 'MODIFIED Item from Collection Alpha',
            'item[collection]' => $collection1->getId(),
            'item[quantity]' => 1,
            'item[visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][0][type]' => DatumTypeEnum::TYPE_TEXT,
            'item[data][0][label]' => 'Shared Field 1',
            'item[data][0][value]' => 'MODIFIED Alpha Value 1',
            'item[data][0][position]' => 1,
            'item[data][0][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
            'item[data][1][type]' => DatumTypeEnum::TYPE_NUMBER,
            'item[data][1][label]' => 'Shared Field 2',
            'item[data][1][value]' => '9999',
            'item[data][1][position]' => 2,
            'item[data][1][visibility]' => VisibilityEnum::VISIBILITY_PUBLIC,
        ]);

        // Assert: 验证 item1 被修改
        $this->assertResponseIsSuccessful();
        \Zenstruck\Foundry\Persistence\refresh($item1);
        $this->assertSame('MODIFIED Alpha Value 1', $item1->getDatumByLabel('Shared Field 1')?->getValue());
        $this->assertSame('9999', $item1->getDatumByLabel('Shared Field 2')?->getValue());

        // 关键验证：item2 的数据没有被影响
        \Zenstruck\Foundry\Persistence\refresh($item2);
        $this->assertSame('Beta Value 1', $item2->getDatumByLabel('Shared Field 1')?->getValue(),
            'Item2 from different collection should NOT be affected by Item1 modification');
        $this->assertSame('200', $item2->getDatumByLabel('Shared Field 2')?->getValue(),
            'Item2 from different collection should NOT be affected by Item1 modification');

        // 通过页面验证数据隔离
        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item1->getId());
        $this->assertResponseIsSuccessful();
        $bodyText1 = $crawler->filter('body')->text();
        $this->assertStringContainsString('MODIFIED Alpha Value 1', $bodyText1);
        $this->assertStringContainsString('9999', $bodyText1);

        $crawler = $this->client->request(Request::METHOD_GET, '/items/' . $item2->getId());
        $this->assertResponseIsSuccessful();
        $bodyText2 = $crawler->filter('body')->text();
        $this->assertStringContainsString('Beta Value 1', $bodyText2);
        $this->assertStringContainsString('200', $bodyText2);
        $this->assertStringNotContainsString('MODIFIED', $bodyText2);
        $this->assertStringNotContainsString('9999', $bodyText2);
    }

    /**
     * API 测试：验证 API 层显式提交 data 时的行为。
     *
     * 根据代码分析：
     * - API Platform 的 Item 资源不会自动应用 template（API 层没有相关逻辑）
     * - 用户需要显式提供 data
     *
     * 此测试验证：
     * 1. 通过 API 创建 item 时显式提供 data，data 能正确保存
     * 2. 显式提供的 data 不会错乱
     */
    public function test_api_creating_item_with_explicit_data_works_correctly(): void
    {
        $user = UserFactory::createOne();
        $client = $this->createClientWithCredentials($user);

        // 创建 template 和 collection（仅用于上下文，API 不会自动应用）
        $template = TemplateFactory::createOne([
            'name' => 'API Template',
            'owner' => $user,
        ]);

        FieldFactory::createOne([
            'name' => 'Template Field',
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

        // Act 1: 通过 API 创建 item，显式提供 data
        $response = $client->request('POST', '/api/items', ['json' => [
            'collection' => '/api/collections/' . $collection->getId(),
            'name' => 'API Created Item',
            'data' => [
                [
                    'type' => DatumTypeEnum::TYPE_TEXT,
                    'label' => 'Explicit Field 1',
                    'value' => 'Explicit Value 1',
                    'position' => 1,
                ],
                [
                    'type' => DatumTypeEnum::TYPE_NUMBER,
                    'label' => 'Explicit Field 2',
                    'value' => '42',
                    'position' => 2,
                ],
                [
                    'type' => DatumTypeEnum::TYPE_DATE,
                    'label' => 'Explicit Field 3',
                    'value' => '2024-01-15',
                    'position' => 3,
                ],
                [
                    'type' => DatumTypeEnum::TYPE_COUNTRY,
                    'label' => 'Explicit Field 4',
                    'value' => 'FR',
                    'position' => 4,
                ],
            ],
        ]]);

        // Assert 1: 验证 item 创建成功
        $this->assertResponseIsSuccessful();
        $this->assertMatchesResourceItemJsonSchema(Item::class);

        $data = $response->toArray();
        $itemId = $data['id'];

        ItemFactory::assert()->exists(['id' => $itemId]);

        // 获取 item 并验证 data
        $items = ItemFactory::findBy(['id' => $itemId]);
        $item = $items[0];

        $itemData = $item->getData()->toArray();
        $this->assertCount(4, $itemData, 'Item should have exactly 4 data fields as explicitly provided');

        // 验证 data 按正确顺序保存（按 position）
        $this->assertSame('Explicit Field 1', $itemData[0]->getLabel());
        $this->assertSame(DatumTypeEnum::TYPE_TEXT, $itemData[0]->getType());
        $this->assertSame('Explicit Value 1', $itemData[0]->getValue());

        $this->assertSame('Explicit Field 2', $itemData[1]->getLabel());
        $this->assertSame(DatumTypeEnum::TYPE_NUMBER, $itemData[1]->getType());
        $this->assertSame('42', $itemData[1]->getValue());

        $this->assertSame('Explicit Field 3', $itemData[2]->getLabel());
        $this->assertSame(DatumTypeEnum::TYPE_DATE, $itemData[2]->getType());
        $this->assertSame('2024-01-15', $itemData[2]->getValue());

        $this->assertSame('Explicit Field 4', $itemData[3]->getLabel());
        $this->assertSame(DatumTypeEnum::TYPE_COUNTRY, $itemData[3]->getType());
        $this->assertSame('FR', $itemData[3]->getValue());

        // 验证没有自动添加 template 的 fields（API 不自动应用 template）
        $templateFieldDatum = $item->getDatumByLabel('Template Field');
        $this->assertNull($templateFieldDatum, 'API should NOT auto-apply template fields');

        // Act 2: 通过 API 获取 item 的 data，验证正确返回
        $dataResponse = $client->request('GET', '/api/items/' . $itemId . '/data');
        $dataData = $dataResponse->toArray();

        $this->assertSame(4, $dataData['totalItems'], 'API should return exactly 4 data items');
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
