<?php

namespace Tests\Feature;

use App\Models\FileUpload;
use App\Models\Receipt_School;
use App\Models\SchoolPrice;
use App\Models\User;
use App\Services\StatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class ReceiptSchoolImageUpdateTest extends TestCase
{
    private $public_path;
    private $status_service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is required for in-memory database tests.');
        }

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $this->public_path = sys_get_temp_dir() . '/receipt_image_test_' . uniqid();
        File::makeDirectory($this->public_path . '/receipt_form_school', 0755, true);
        File::makeDirectory($this->public_path . '/receipts_form_school', 0755, true);
        $this->app->instance('path.public', $this->public_path);

        $this->CreateTables();

        $this->status_service = Mockery::mock(StatusService::class);
        $this->status_service->shouldReceive('updateStatus')->andReturnNull()->byDefault();
        $this->app->instance(StatusService::class, $this->status_service);

        $user = new User();
        $user->forceFill(['id' => 1, 'name' => 'Tester']);
        $this->actingAs($user);
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        DB::table('subjects')->insert([
            ['id' => 1, 'title' => 'Math', 'group' => 'M', 'promotion' => 'no'],
            ['id' => 2, 'title' => 'Promo', 'group' => 'M', 'promotion' => 'yes'],
        ]);
        DB::table('students')->insert(['id' => 10, 'first_name' => 'Aa', 'last_name' => 'Bb']);
    }

    protected function tearDown(): void
    {
        if ($this->public_path) {
            File::deleteDirectory($this->public_path);
        }
        Mockery::close();

        parent::tearDown();
    }

    /** @test */
    public function ReplacingTheOnlyImageSavesTheNewImageWithoutATrailingSeparator()
    {
        $receipt = $this->MakeReceipt('old.jpg');
        $this->MakePendingImage('new.jpg', 'stored_new.jpg');

        $this->put("/receipt_school/delete/old.jpg/{$receipt->id}")->assertOk();
        $this->assertSame('', $receipt->fresh()->file_att);

        $this->SaveReceipt($receipt, ['img' => ['new.jpg']])->assertJsonStructure(['success']);

        $this->assertSame('stored_new.jpg', $receipt->fresh()->file_att);
        $this->assertFileExists($this->public_path . '/receipts_form_school/stored_new.jpg');
        $this->assertFileDoesNotExist($this->public_path . '/receipt_form_school/stored_new.jpg');
        $this->assertSame(0, FileUpload::count());
    }

    /** @test */
    public function NewImagesAreAppendedToExistingImages()
    {
        $receipt = $this->MakeReceipt('old.jpg|');
        $this->MakePendingImage('a.jpg', 'stored_a.jpg');
        $this->MakePendingImage('b.jpg', 'stored_b.jpg');

        $this->SaveReceipt($receipt, ['img' => ['a.jpg', 'b.jpg', 'a.jpg']])->assertJsonStructure(['success']);

        $this->assertSame('old.jpg|stored_a.jpg|stored_b.jpg', $receipt->fresh()->file_att);
    }

    /** @test */
    public function SavingWithoutNewImagesKeepsExistingImages()
    {
        $receipt = $this->MakeReceipt('old.jpg');

        $this->SaveReceipt($receipt)->assertJsonStructure(['success']);

        $this->assertSame('old.jpg', $receipt->fresh()->file_att);
    }

    /** @test */
    public function AFilenameInTheUrlCannotUpdateAnotherReceipt()
    {
        $other = $this->MakeReceipt('other.jpg', 9);
        $receipt = $this->MakeReceipt('9abc.jpg', 1365);

        $this->putJson('/receipt_school/save/9abc.jpg', $this->Payload($receipt))->assertStatus(405);

        $this->assertSame(1, SchoolPrice::where('rid', $other->id)->count());
        $this->assertSame('2026-01-01', $other->fresh()->submission_date);
    }

    /** @test */
    public function AMismatchedReceiptIdIsRejected()
    {
        $other = $this->MakeReceipt('other.jpg', 9);
        $receipt = $this->MakeReceipt('old.jpg', 1365);

        $this->putJson('/receipt_school/save/9', $this->Payload($receipt))->assertJsonStructure(['errors']);
        $this->putJson('/receipt_school/save/99999', $this->Payload($receipt))->assertOk()->assertJsonStructure(['errors']);

        $this->assertSame('other.jpg', $other->fresh()->file_att);
        $this->assertSame('2026-01-01', $other->fresh()->submission_date);
    }

    /** @test */
    public function AMissingUploadIsReportedInsteadOfBeingSilentlyDropped()
    {
        $receipt = $this->MakeReceipt('old.jpg');
        $this->MakePendingImage('nofile.jpg', 'stored_nofile.jpg', false);

        $this->SaveReceipt($receipt, ['img' => ['never_uploaded.jpg']])->assertJsonStructure(['errors']);
        $this->SaveReceipt($receipt, ['img' => ['nofile.jpg']])->assertJsonStructure(['errors']);

        $this->assertSame('old.jpg', $receipt->fresh()->file_att);
        $this->assertSame('2026-01-01', $receipt->fresh()->submission_date);
    }

    /**
     * @test
     * @dataProvider FailingPayloads
     */
    public function AValidationErrorKeepsThePendingImageForTheNextAttempt(array $payload)
    {
        $receipt = $this->MakeReceipt('old.jpg');
        $this->MakePendingImage('new.jpg', 'stored_new.jpg');
        // คอร์สเดิมของนักเรียนคนเดียวกันในใบอื่น ใช้ทดสอบ period ซ้อนทับ
        SchoolPrice::create(['rid' => 500, 'student_id' => 10, 'subject' => 1, 'period' => '2026-09 - 2026-09', 'course_type' => 1]);

        $this->SaveReceipt($receipt, $payload + ['img' => ['new.jpg']])->assertJsonStructure(['errors']);

        $this->assertSame('old.jpg', $receipt->fresh()->file_att);
        $this->assertSame('2026-01-01', $receipt->fresh()->submission_date);
        $this->assertFileExists($this->public_path . '/receipt_form_school/stored_new.jpg');

        $this->SaveReceipt($receipt, ['img' => ['new.jpg']])->assertJsonStructure(['success']);
        $this->assertSame('old.jpg|stored_new.jpg', $receipt->fresh()->file_att);
    }

    public static function FailingPayloads(): array
    {
        return [
            'missing date' => [['submission_date' => '']],
            'missing student' => [['student' => null]],
            'overlapping period' => [['rrperiod' => ['2026-09 - 2026-09']]],
            'mixed promotion subjects' => [['rrsub' => [1, 2], 'student_id' => [10, 10]]],
        ];
    }

    /** @test */
    public function AServerErrorRollsBackDataAndRestoresThePendingImage()
    {
        $receipt = $this->MakeReceipt('old.jpg');
        $this->MakePendingImage('new.jpg', 'stored_new.jpg');
        $this->status_service->shouldReceive('updateStatus')->once()->andThrow(new \RuntimeException('boom'));

        $this->SaveReceipt($receipt, ['img' => ['new.jpg']])->assertStatus(500);

        $this->assertSame('old.jpg', $receipt->fresh()->file_att);
        $this->assertSame('2026-01-01', $receipt->fresh()->submission_date);
        $this->assertSame(1, SchoolPrice::where('rid', $receipt->id)->count());
        $this->assertSame(1, FileUpload::where('oldname', 'new.jpg')->count());
        $this->assertFileExists($this->public_path . '/receipt_form_school/stored_new.jpg');
    }

    /** @test */
    public function DeletingOneImageKeepsTheOthersAndSupportsSpecialCharacters()
    {
        $name = "5ใบเสร็จ #1 100% it's.jpg";
        $receipt = $this->MakeReceipt("first.jpg|{$name}|last.jpg|");

        $response = $this->put('/receipt_school/delete/' . rawurlencode($name) . "/{$receipt->id}")->assertOk();

        $this->assertSame('first.jpg|last.jpg', $receipt->fresh()->file_att);
        $this->assertStringContainsString('first.jpg', $response->json('imgs'));
        $this->assertStringContainsString('last.jpg', $response->json('imgs'));
    }

    /** @test */
    public function UploadStoresAnImageUnderASafeName()
    {
        $this->postJson('/receipt_school/upload', ['file' => [
            UploadedFile::fake()->image('สลิป #1.png', 20, 20),
        ]])->assertOk();

        $upload = FileUpload::first();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}_\d+\.png$/', $upload->filename);
        $this->assertFileExists($this->public_path . '/receipt_form_school/' . $upload->filename);
    }

    /** @test */
    public function UploadRejectsFilesThatAreNotImagesOrExceedTheServerLimit()
    {
        $php_file = UploadedFile::fake()->createWithContent('slip.php', '<?php echo 1;');
        $this->postJson('/receipt_school/upload', ['file' => [$php_file]])->assertStatus(422)->assertJsonStructure(['message']);

        $too_large = new UploadedFile($this->public_path . '/missing.jpg', 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $this->postJson('/receipt_school/upload', ['file' => [$too_large]])->assertStatus(422)->assertJsonStructure(['message']);

        $this->postJson('/receipt_school/upload')->assertStatus(422);
        $this->assertSame(0, FileUpload::count());
    }

    /** @test */
    public function RemovingAPendingUploadIsSafeToRepeat()
    {
        $this->MakePendingImage('new.jpg', 'stored_new.jpg');

        $this->post('/receipt_school/upload/delete', ['name' => 'new.jpg'])->assertOk();
        $this->post('/receipt_school/upload/delete', ['name' => 'new.jpg'])->assertOk();

        $this->assertSame(0, FileUpload::count());
        $this->assertFileDoesNotExist($this->public_path . '/receipt_form_school/stored_new.jpg');
    }

    private function SaveReceipt(Receipt_School $receipt, array $overrides = [])
    {
        return $this->putJson("/receipt_school/save/{$receipt->id}", $this->Payload($receipt, $overrides));
    }

    private function Payload(Receipt_School $receipt, array $overrides = []): array
    {
        $payload = $overrides + [
            'id_parent' => (string) $receipt->id,
            'submission_date' => '2026-02-02',
            'payment_type' => '1',
            'name_parent' => '5',
            'student' => ['10'],
            'is_vat' => 1,
            'student_id' => ['10'],
            'rrsub' => ['1'],
            'rrperiod' => ['2026-06 - 2026-06'],
        ];
        $defaults = [
            'rrid' => '1', 'rrcourse' => '1', 'rrlevel' => '1', 'rrweek' => '4', 'rrqty' => '1',
            'rrbook' => '0', 'rrbookprice' => '0', 'rrtype' => '', 'rrdiscount' => '0', 'rrprice' => '1',
            'rrtotal' => '100', 'media_price' => '', 'media_name' => '', 'entrance_fee' => '0',
        ];
        foreach ($defaults as $key => $value) {
            $payload += [$key => array_fill(0, count($payload['rrsub']), $value)];
        }

        return $payload;
    }

    private function MakeReceipt(string $file_att, int $id = 1): Receipt_School
    {
        $receipt = new Receipt_School();
        $receipt->forceFill([
            'id' => $id,
            'receipt_number' => '00260100' . $id,
            'type' => 0,
            'submission_date' => '2026-01-01',
            'pid' => '10',
            'file_att' => $file_att,
        ])->save();
        SchoolPrice::create([
            'rid' => $id,
            'student_id' => 10,
            'subject' => 1,
            'period' => '2026-06 - 2026-06',
            // ใบเสร็จอื่นเป็นหนังสือ เพื่อไม่ให้ period ซ้อนกันเอง
            'course_type' => $id === 9 ? 2 : 1,
        ]);

        return $receipt;
    }

    private function MakePendingImage(string $oldname, string $filename, bool $with_file = true): void
    {
        $upload = new FileUpload();
        $upload->oldname = $oldname;
        $upload->filename = $filename;
        $upload->save();

        if ($with_file) {
            File::put($this->public_path . '/receipt_form_school/' . $filename, 'image');
        }
    }

    private function CreateTables(): void
    {
        $string_table = function (string $name, array $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->increments('id');
                foreach ($columns as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
            });
        };

        $string_table('file_uploads', ['filename', 'oldname']);
        $string_table('students', ['first_name', 'last_name']);
        $string_table('subjects', ['title', 'group', 'promotion']);
        $string_table('receipt_school', array_merge((new Receipt_School())->getFillable()));
        $string_table('activity_logs', [
            'user_id', 'action', 'description', 'ip_address', 'user_agent',
            'model_type', 'model_id', 'data_before', 'data_after',
        ]);
        Schema::create('school_price', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('rid')->nullable();
            foreach (array_diff((new SchoolPrice())->getFillable(), ['rid', 'created_at', 'updated_at']) as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });
    }
}
