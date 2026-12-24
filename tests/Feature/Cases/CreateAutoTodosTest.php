<?php

namespace Tests\Feature\Cases;

use App\Actions\Cases\CreateAutoTodos;
use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Models\CustomerCase;
use App\Models\Todo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * 自動のやることの、文言・期限・種類。日数の決まりは config/status_todos.php にある
 */
class CreateAutoTodosTest extends TestCase
{
    use RefreshDatabase;

    public function test_todo_is_saved_with_title_and_due_date(): void
    {
        $this->travelTo('2027-02-10 23:30');
        $case = CustomerCase::factory()->create();

        $todos = $this->create($case, 'hearing');

        $this->assertCount(1, $todos);
        $todo = Todo::query()->sole();
        $this->assertSame('希望条件を聞く', $todo->title);
        $this->assertSame('2027-02-11', $todo->due_date?->toDateString());
        $this->assertSame(TodoSource::Auto, $todo->source);
        $this->assertSame(TodoKey::Hearing, $todo->auto_key);
        $this->assertSame($case->id, $todo->customer_case_id);
        $this->assertSame($case->company_id, $todo->company_id);
        // 人が足したものではないので、作った人は空
        $this->assertNull($todo->created_by);
        $this->assertNull($todo->completed_at);
    }

    // 1か月後が、ない日（2月31日）になるときは、その月の最後の日にする（3月にはみ出さない）
    public function test_months_do_not_overflow(): void
    {
        $this->travelTo('2027-01-31 10:00');

        $todo = $this->create(CustomerCase::factory()->create(), 'moved_in')->sole();

        $this->assertSame('2027-02-28', $todo->due_date?->toDateString());
    }

    public function test_one_key_can_create_two_todos(): void
    {
        $titles = $this->create(CustomerCase::factory()->create(), 'contract')->pluck('title')->all();

        $this->assertSame(['初期費用を確定して送る', '重要事項説明の日程を決める'], $titles);
        $this->assertDatabaseCount('todos', 2);
    }

    // 「内見の感想を聞く」は、今日ではなく内見日から数える
    public function test_viewing_followup_is_counted_from_viewing_date(): void
    {
        $this->travelTo('2027-02-10 10:00');
        $case = CustomerCase::factory()->create(['viewing_date' => '2027-02-20']);

        $this->assertSame('2027-02-21', $this->create($case, 'viewing_followup')->sole()->due_date?->toDateString());
    }

    public function test_form_submitted_has_form_as_source(): void
    {
        $this->assertSame(TodoSource::Form, $this->create(CustomerCase::factory()->create(), 'form_submitted')->sole()->source);
    }

    // 場面の名前と、保存する種類（auto_key）がちがうものもある
    public function test_auto_key_is_taken_from_config(): void
    {
        $this->assertSame(TodoKey::ApplyForm, $this->create(CustomerCase::factory()->create(), 'apply_form_web')->sole()->auto_key);
    }

    // 打ちまちがえた名前は、何も作らずに終わらせず、エラーにして気づけるようにする
    public function test_unknown_key_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->create(CustomerCase::factory()->create(), 'hearin');
    }

    /** @return Collection<int, Todo> */
    private function create(CustomerCase $case, string $key): Collection
    {
        return app(CreateAutoTodos::class)->handle($case, $key);
    }
}
