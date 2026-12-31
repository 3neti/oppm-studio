<?php

use App\Services\StudioPlanBuilder;
use App\Services\StudioYaml;
use App\Services\WorkPlanRenderer;

it('opens each store review in Studio and renders the one-page scorecard', function (int $day, int $complete, int $replies, int $orders, string $followUp): void {
    $draft = app(StudioYaml::class)->import(file_get_contents(resource_path("oppm/first_100_orders_day_{$day}.yaml")));
    $plan = app(StudioPlanBuilder::class)->guestPlan($draft);
    $source = $draft['source'];
    expect($source['header']['date'])->toBe("Day $day of 30")
        ->and($source['timeline']['periods'])->toBe(30)
        ->and($source['risks'][0]['status'])->toBe($followUp)
        ->and(array_column($source['dashboard'], 'current'))->toBe([$day === 1 ? 0 : 8, $replies, $orders])
        ->and(array_column($source['dashboard'], 'target'))->toBe([8, 45, 100]);
    $tasks = collect($plan->initiatives->all());
    expect($tasks->filter(fn ($task) => $task->status() === 'complete'))->toHaveCount($complete);
    foreach ($tasks as $task) {
        $through = min($task->end_month, $day);
        expect($task->completed_months)->toBe($day === 1 || $through < $task->start_month ? [] : range($task->start_month, $through));
    }
    $pdf = app(WorkPlanRenderer::class)->render($plan, true);
    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1)
        ->and(str_replace("\0", '', pdfPageCommands($pdf)))->toContain("Day $day of 30", "$complete of 16 tasks complete");
})->with([[1, 0, 0, 0, 'pending'], [14, 9, 30, 24, 'immediate'], [21, 11, 45, 49, 'resolved']]);

it('matches the selected landing page, downloads and workspace for every review', function (): void {
    $this->withoutVite();
    $home = $this->get(route('home'))->assertOk();
    $reviews = [$home->inertiaProps('examples')[0], ...$home->inertiaProps('orderReviews')];
    expect(array_column($reviews, 'key'))->toBe(['orders', 'orders-14', 'orders-21']);
    foreach ([1 => 0, 14 => 24, 21 => 49] as $day => $paid) {
        $review = array_shift($reviews);
        $key = $review['key'];
        expect($review['score'])->toBe("$paid / 100 paid orders");
        $this->get(route('examples.download', [$key, 'yaml']))->assertContent(file_get_contents(resource_path("oppm/first_100_orders_day_$day.yaml")));
        $pdf = $this->get(route('examples.download', [$key, 'pdf']))->assertDownload("oppm-$key.pdf");
        expect(str_replace("\0", '', pdfPageCommands($pdf->getContent())))->toContain("Day $day of 30");
        $this->post(route('studio.startExample', $key), ['replace' => true])->assertRedirect(route('studio'));
        expect($this->get(route('studio'))->inertiaProps('elements'))->toEqual($review['elements']);
    }
    $this->get(route('examples.download', ['orders-30', 'yaml']))->assertNotFound();
});

it('starts a personalized copy at day one without the review scenario', function (): void {
    $this->post(route('studio.startExample', 'orders-21'), ['mode' => 'mine', 'project' => 'New store', 'leader' => 'Kim', 'objective' => 'Open for sales', 'budget' => 2500])->assertSessionHasNoErrors();
    $source = session('studio.guest.v1.source');
    expect($source['header']['date'])->toBe('Day 1 of 30')
        ->and(array_column($source['dashboard'], 'current'))->toBe([0, 0, 0, 0])
        ->and(json_encode($source))->not->toContain('Ana Reyes', 'Ben', 'Cara', 'Day 23', 'completed_periods');
});

it('counts review days as a single demo and leaves previews untracked', function (): void {
    $this->withoutVite();
    $base = 'https://oppm-studio.3neti.com';
    $this->get($base.'/')->assertOk();
    $this->post($base.'/studio/examples/orders-14')->assertSessionHasNoErrors();
    $this->post($base.'/studio/examples/orders-21', ['replace' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('beta_activity_days', ['count_visit' => 1, 'count_explore' => 1, 'demo_orders' => 1]);
});
