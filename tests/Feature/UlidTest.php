<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\CostEstimate;
use App\Models\CustomerCase;
use App\Models\DisclosureDocument;
use App\Models\FixedFee;
use App\Models\GuaranteeCompany;
use App\Models\ManagementCompany;
use App\Models\Message;
use App\Models\Property;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

// URL や画面に番号が出るテーブルは、id を連番ではなく ULID（当てにくい26文字の番号）にする
class UlidTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string<Model>> */
    private const ULID_MODELS = [
        Company::class, User::class, BlockedEmail::class, CustomerCase::class, Todo::class, Message::class, Application::class,
        GuaranteeCompany::class, FixedFee::class, ManagementCompany::class, Property::class, CostEstimate::class, DisclosureDocument::class,
    ];

    // DB の列は26文字で、モデルは保存するときに ULID を自分で作る
    public function test_ids_are_ulids(): void
    {
        foreach (self::ULID_MODELS as $class) {
            $model = new $class;

            $this->assertSame('char(26)', Schema::getColumnType($model->getTable(), 'id', true), $class);
            $this->assertSame(['id'], $model->uniqueIds(), $class);
            $this->assertTrue(Str::isUlid($model->newUniqueId()), $class);
            $this->assertFalse($model->getIncrementing(), $class);
        }
    }

    // HasUlids（モデル）と id の型（DB）が、全部のモデルでそろっている。片方だけだと、保存するときに失敗する
    public function test_every_model_matches_its_id_column(): void
    {
        $ulid = [];
        foreach (File::glob(app_path('Models/*.php')) as $file) {
            /** @var class-string<Model> $class */
            $class = 'App\\Models\\'.basename($file, '.php');
            $usesTrait = in_array(HasUlids::class, class_uses_recursive($class), true);

            $this->assertSame($usesTrait, Schema::getColumnType((new $class)->getTable(), 'id', true) === 'char(26)', $class);

            if ($usesTrait) {
                $ulid[] = $class;
            }
        }

        $this->assertEqualsCanonicalizing(self::ULID_MODELS, $ulid);
    }

    // ほかのテーブルを指す列は、指す先の id と同じ型にする
    public function test_foreign_keys_have_same_type_as_referenced_id(): void
    {
        $checked = 0;

        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                $this->assertSame(
                    Schema::getColumnType($key['foreign_table'], $key['foreign_columns'][0], true),
                    Schema::getColumnType($table['name'], $key['columns'][0], true),
                    "{$table['name']}.{$key['columns'][0]}",
                );
                $checked++;
            }
        }

        $this->assertGreaterThan(40, $checked);

        // 外部キーではないが、ULID が入る列
        foreach (['sessions' => 'user_id', 'audit_logs' => 'subject_id', 'guarantee_companies' => 'default_company_id'] as $table => $column) {
            $this->assertSame('char(26)', Schema::getColumnType($table, $column, true), "{$table}.{$column}");
        }
    }

    // ULID を知っていても、ほかの会社の案件は 404。連番で試しても 404
    public function test_ulid_url_opens_only_own_company_data(): void
    {
        Route::middleware(['web', 'auth'])->get('test-cases/{case}', fn (CustomerCase $case) => $case->nickname);

        $mine = CustomerCase::factory()->create();
        $other = CustomerCase::factory()->create();
        $this->actingAs(User::factory()->active()->create(['company_id' => $mine->company_id]));

        $this->get("/test-cases/{$mine->id}")->assertOk()->assertSee($mine->nickname);
        $this->get("/test-cases/{$other->id}")->assertNotFound();
        $this->get('/test-cases/1')->assertNotFound();
    }
}
