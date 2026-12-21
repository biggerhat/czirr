<?php

namespace App\Providers;

use App\Models\Event;
use App\Observers\EventObserver;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Event::observe(EventObserver::class);
        \App\Support\FamilyRealtime::register();
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(! app()->isProduction());

        // Generous per-user cap on the authenticated app (the list view polls every 5s).
        RateLimiter::for('family', fn (Request $request) => Limit::perMinute(300)
            ->by($request->user()?->id ?: $request->ip()));

        // API tokens: 60 calls a minute per token (or per address when no/invalid token is sent).
        RateLimiter::for('api-token', fn (Request $request) => Limit::perMinute(60)
            ->by($request->bearerToken() ? 'tok:'.sha1($request->bearerToken()) : 'ip:'.$request->ip()));

        if (app()->isProduction()) {
            URL::forceHttps();
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $this->registerSargableDateMacros();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );
    }

    /**
     * `whereDate()`/`whereMonth()` wrap the column in DATE()/MONTH(), which stops MySQL using an index on it.
     * These compare the bare column against plain `Y-m-d` strings instead — which also works for the
     * `Y-m-d H:i:s` values the date casts store in SQLite, and for DATETIME columns.
     */
    private function registerSargableDateMacros(): void
    {
        QueryBuilder::macro('whereCalendarDay', function (string $column, mixed $operatorOrDate, mixed $date = null) {
            /** @var QueryBuilder $this */
            [$op, $value] = func_num_args() === 2 ? ['=', $operatorOrDate] : [$operatorOrDate, $date];
            $day = \Carbon\Carbon::parse($value)->startOfDay();
            $start = $day->toDateString();
            $next = $day->copy()->addDay()->toDateString();

            return match ($op) {
                '=' => $this->where($column, '>=', $start)->where($column, '<', $next),
                '<' => $this->where($column, '<', $start),
                '<=' => $this->where($column, '<', $next),
                '>' => $this->where($column, '>=', $next),
                '>=' => $this->where($column, '>=', $start),
                default => throw new \InvalidArgumentException("Unsupported operator [{$op}]."),
            };
        });

        QueryBuilder::macro('whereInMonth', function (string $column, int $year, int $month) {
            /** @var QueryBuilder $this */
            $first = \Carbon\Carbon::create($year, $month, 1)->startOfDay();

            return $this->where($column, '>=', $first->toDateString())->where($column, '<', $first->copy()->addMonth()->toDateString());
        });
    }
}
