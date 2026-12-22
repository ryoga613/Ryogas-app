<?php

namespace Tests\Feature;

use App\Enums\Counterpart;
use App\Enums\DisclosureStatus;
use App\Enums\EstimateType;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Enums\WishSource;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\CaseStatusHistory;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\CostEstimate;
use App\Models\CostEstimateItem;
use App\Models\CustomerCase;
use App\Models\CustomerWish;
use App\Models\DisclosureDocument;
use App\Models\DisclosureTemplate;
use App\Models\FixedFee;
use App\Models\GuaranteeCompany;
use App\Models\ManagementCompany;
use App\Models\Message;
use App\Models\Property;
use App\Models\PropertyDisclosure;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * 全部のモデルの、全部のリレーションが、正しい相手を返すかを確かめる。
 * リレーションを足したら expected() にも足す（足し忘れると、test_every_relation_is_listed が落ちる）
 */
class RelationTest extends TestCase
{
    use RefreshDatabase;

    // 1件ずつたどっても、with() でまとめて読んでも、同じ正しい相手が返る（2つは SQL の作られ方がちがうので、両方を見る）
    public function test_every_relation_returns_the_right_models(): void
    {
        foreach ($this->expected() as [$model, $relations]) {
            foreach ($relations as $name => $related) {
                $label = $model::class."::{$name}";
                $want = $this->keysOf($related);

                $this->assertSame($want, $this->keysOf($model->newQuery()->findOrFail($model->getKey())->getRelationValue($name)), "{$label}（1件ずつ）");

                $loaded = $model->newQuery()->with($name)->findOrFail($model->getKey());
                $this->assertSame($want, $this->keysOf($loaded->getRelation($name)), "{$label}（with）");
            }
        }
    }

    // モデルに書いてあるリレーションが、全部 expected() にのっている
    public function test_every_relation_is_listed(): void
    {
        $listed = [];
        foreach ($this->expected() as [$model, $relations]) {
            foreach (array_keys($relations) as $name) {
                $listed[] = $model::class."::{$name}";
            }
        }

        $defined = [];
        foreach (File::glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, Model::class) || is_subclass_of($class, Pivot::class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType();
                // Laravel の中のメソッド（hasMany() など）は引数があるので、引数のないものだけを見る
                if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Relation::class)
                    && $method->getNumberOfParameters() === 0) {
                    $defined[] = "{$class}::{$method->getName()}";
                }
            }
        }

        $this->assertNotEmpty($defined);
        $this->assertEqualsCanonicalizing($defined, $listed);
    }

    /**
     * 「このモデルの、このリレーションは、この相手」の一覧。
     * まちがった相手をつかんだときに気づけるように、べつの会社のデータも先に入れておく
     *
     * @return list<array{Model, array<string, Model|list<Model>>}>
     */
    private function expected(): array
    {
        Application::factory()->create();
        Todo::factory()->create();

        $m = $this->makeCompanyRows();
        $m += $this->makeCaseRows($m);
        $m += $this->makePaperRows($m);

        return [...$this->companyRelations($m), ...$this->caseRelations($m), ...$this->paperRelations($m)];
    }

    /**
     * 会社・社員・会社のルール・物件を1行ずつ作る
     *
     * @return array<string, Model>
     */
    private function makeCompanyRows(): array
    {
        $company = Company::factory()->create();
        $own = ['company_id' => $company->id];
        $admin = User::factory()->admin()->create($own);
        $template = DisclosureTemplate::query()->create(['name' => '重説', 'view_name' => 'x', 'fields' => []]);
        $setting = CompanySetting::query()->where($own)->sole(); // 会社の Factory がいっしょに作る
        $setting->update(['disclosure_template_id' => $template->id]);
        // 1つのテーブルに社員を指す列がいくつもある重説では、列ごとにべつの人を入れる（列を取りちがえても気づけるように）
        $takken = User::factory()->active()->create($own);
        $approver = User::factory()->active()->create($own);
        $management = ManagementCompany::factory()->create($own);
        $property = Property::factory()->create($own + ['management_company_id' => $management->id]);

        return [
            'company' => $company, 'admin' => $admin, 'takken' => $takken, 'approver' => $approver, 'template' => $template, 'setting' => $setting,
            'management' => $management, 'property' => $property,
            'guarantee' => GuaranteeCompany::factory()->create($own),
            'fee' => FixedFee::query()->forceCreate($own + ['name' => '鍵交換', 'amount' => 22000, 'sort_order' => 1]),
            'propertyDisclosure' => PropertyDisclosure::query()->forceCreate($own + [
                'property_id' => $property->id, 'items' => [], 'updated_by' => $admin->id,
            ]),
            'blocked' => BlockedEmail::query()->create([
                'email' => 'blocked@a.test', 'reported_company_id' => $company->id, 'reported_by' => $admin->id,
            ]),
        ];
    }

    /**
     * 案件と、案件にぶら下がるものを1行ずつ作る
     *
     * @param  array<string, Model>  $m
     * @return array<string, Model>
     */
    private function makeCaseRows(array $m): array
    {
        $own = ['company_id' => $m['company']->getKey()];
        $by = $m['admin']->getKey();
        $case = CustomerCase::factory()->create($own + ['deleted_by' => $by]);
        $case->assignees()->attach($by, ['is_primary' => true]);
        $message = Message::query()->forceCreate($own + [
            'customer_case_id' => $case->id, 'channel' => MessageChannel::Phone, 'direction' => MessageDirection::In,
            'counterpart' => Counterpart::Customer, 'body' => '内見の希望', 'occurred_at' => now(), 'created_by' => $by,
        ]);

        return [
            'case' => $case, 'message' => $message,
            'wish' => CustomerWish::query()->create(['customer_case_id' => $case->id, 'source' => WishSource::cases()[0], 'created_by' => $by]),
            'history' => CaseStatusHistory::query()->create(['customer_case_id' => $case->id, 'to_status' => $case->status, 'changed_by' => $by]),
            'todo' => Todo::factory()->create($own + [
                'customer_case_id' => $case->id, 'message_id' => $message->id, 'created_by' => $by, 'completed_at' => null,
            ]),
            'doneTodo' => Todo::factory()->create($own + ['customer_case_id' => $case->id, 'completed_at' => now()]),
            'log' => AuditLog::query()->forceCreate($own + [
                'user_id' => $by, 'action' => 'case.viewed', 'subject_type' => 'customer_case', 'subject_id' => $case->id,
            ]),
        ];
    }

    /**
     * 申込み・重説・見積もりを1行ずつ作る
     *
     * @param  array<string, Model>  $m
     * @return array<string, Model>
     */
    private function makePaperRows(array $m): array
    {
        $own = ['company_id' => $m['company']->getKey()];
        $by = $m['admin']->getKey();
        $link = ['customer_case_id' => $m['case']->getKey(), 'property_id' => $m['property']->getKey(), 'created_by' => $by];
        $application = Application::factory()->create($own + $link);
        $estimate = CostEstimate::query()->forceCreate($own + $link + [
            'property_name' => '〇〇マンション302', 'move_in_date' => '2027-01-01', 'type' => EstimateType::Estimate,
            'guarantee_company_id' => $m['guarantee']->getKey(), 'total' => 100000,
        ]);

        return [
            'application' => $application, 'estimate' => $estimate,
            'item' => CostEstimateItem::query()->create(['cost_estimate_id' => $estimate->id, 'name' => '敷金', 'amount' => 80000, 'sort_order' => 1]),
            'document' => DisclosureDocument::query()->forceCreate($own + [
                'application_id' => $application->id, 'disclosure_template_id' => $m['template']->getKey(), 'content' => [],
                'status' => DisclosureStatus::cases()[0], 'created_by' => $by,
                'takken_user_id' => $m['takken']->getKey(), 'approved_by' => $m['approver']->getKey(),
            ]),
        ];
    }

    /**
     * @param  array<string, Model>  $m
     * @return list<array{Model, array<string, Model|list<Model>>}>
     */
    private function companyRelations(array $m): array
    {
        $company = ['company' => $m['company']];

        return [
            [$m['company'], [
                'users' => [$m['admin'], $m['takken'], $m['approver']], 'admins' => $m['admin'], 'setting' => $m['setting'], 'guaranteeCompanies' => $m['guarantee'],
                'fixedFees' => $m['fee'], 'managementCompanies' => $m['management'], 'properties' => $m['property'], 'customerCases' => $m['case'],
            ]],
            [$m['admin'], $company + ['assignedCases' => $m['case']]],
            [$m['setting'], $company + ['disclosureTemplate' => $m['template']]],
            [$m['template'], ['documents' => $m['document']]],
            [$m['guarantee'], $company + ['costEstimates' => $m['estimate']]],
            [$m['fee'], $company],
            [$m['management'], $company + ['properties' => $m['property']]],
            [$m['property'], $company + [
                'managementCompany' => $m['management'], 'disclosure' => $m['propertyDisclosure'],
                'applications' => $m['application'], 'costEstimates' => $m['estimate'],
            ]],
            [$m['propertyDisclosure'], $company + ['property' => $m['property'], 'updater' => $m['admin']]],
            [$m['blocked'], ['reportedCompany' => $m['company'], 'reporter' => $m['admin']]],
        ];
    }

    /**
     * @param  array<string, Model>  $m
     * @return list<array{Model, array<string, Model|list<Model>>}>
     */
    private function caseRelations(array $m): array
    {
        $company = ['company' => $m['company']];
        $case = ['customerCase' => $m['case']];
        $creator = ['creator' => $m['admin']];

        return [
            [$m['case'], $company + [
                'wishes' => $m['wish'], 'currentWish' => $m['wish'], 'assignees' => $m['admin'], 'statusHistories' => $m['history'],
                'todos' => [$m['todo'], $m['doneTodo']], 'openTodos' => $m['todo'], 'messages' => $m['message'], 'applications' => $m['application'],
                'costEstimates' => $m['estimate'], 'deleter' => $m['admin'],
            ]],
            [$m['wish'], $case + $creator],
            [$m['history'], $case + ['changer' => $m['admin']]],
            [$m['message'], $company + $case + $creator],
            [$m['todo'], $company + $case + $creator + ['message' => $m['message']]],
            [$m['log'], $company + ['user' => $m['admin'], 'subject' => $m['case']]],
        ];
    }

    /**
     * @param  array<string, Model>  $m
     * @return list<array{Model, array<string, Model|list<Model>>}>
     */
    private function paperRelations(array $m): array
    {
        $shared = ['company' => $m['company'], 'customerCase' => $m['case'], 'property' => $m['property'], 'creator' => $m['admin']];

        return [
            [$m['application'], $shared + ['disclosureDocuments' => $m['document']]],
            [$m['estimate'], $shared + ['items' => $m['item'], 'guaranteeCompany' => $m['guarantee']]],
            [$m['item'], ['costEstimate' => $m['estimate']]],
            [$m['document'], [
                'company' => $m['company'], 'application' => $m['application'], 'template' => $m['template'],
                'takkenUser' => $m['takken'], 'creator' => $m['admin'], 'approver' => $m['approver'],
            ]],
        ];
    }

    /** @return list<string> 並び順に関係なく比べられるように、そろえて返す */
    private function keysOf(mixed $result): array
    {
        return Collection::wrap($result)->map(fn (Model $m): string => $m::class.':'.$m->getKey())->sort()->values()->all();
    }
}
