<?php

use Clarynaa\Hr\Blacklist;
use Clarynaa\Hr\Directory as EveDirectory;
use Clarynaa\Hr\HrController;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\ValidationException;
use Seat\Web\Models\Squads\SquadMember;
use Seat\Web\Observers\SquadMemberObserver;

require __DIR__.'/../vendor/autoload.php';

function check(bool $ok, string $label): void
{
    if (! $ok) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

$app = new class extends Container {
    public function abort($code, $message, $headers): void { throw new RuntimeException($message, $code); }
};
Container::setInstance($app);
Facade::setFacadeApplication($app);
$app['config'] = new Repository();
$db = new Manager($app);
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
$db->setEventDispatcher(new Dispatcher($app));
$db->bootEloquent();
$app['db'] = $db->getDatabaseManager();
$app['db.schema'] = $db->getConnection()->getSchemaBuilder();
$app[AuthFactory::class] = new class {
    public function check() { return false; }
    public function id() { return 42; }
};
$app[ViewFactory::class] = new class {
    public function make($view, $data) { return $data; }
};
$app['redirect'] = new class {
    public function route(...$args) { return $this; }
    public function with(...$args) { return $this; }
};
Validator::swap(new Illuminate\Validation\Factory(new Translator(new ArrayLoader(), 'en')));
Request::macro('validate', function ($rules) {
    return Validator::make($this->all(), $rules)->validate();
});
Gate::swap(new class {
    public array $permissions = [];
    public function allows($ability) { return in_array($ability, $this->permissions, true); }
    public function authorize($ability) { abort_unless($this->allows($ability), 403); }
});

$migration = require glob(__DIR__.'/../database/migrations/*.php')[0];
$migration->up();
DB::unprepared(<<<'SQL'
CREATE TABLE global_settings (name TEXT PRIMARY KEY, value TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE squads (id INTEGER PRIMARY KEY, type TEXT, name TEXT);
CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE squad_member (squad_id INTEGER, user_id INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY(squad_id,user_id));
CREATE TABLE squad_role (squad_id INTEGER, role_id INTEGER);
CREATE TABLE roles (id INTEGER PRIMARY KEY);
CREATE TABLE role_user (role_id INTEGER, user_id INTEGER);
CREATE TABLE refresh_tokens (user_id INTEGER, character_id INTEGER, deleted_at TEXT);
CREATE TABLE character_affiliations (character_id INTEGER, corporation_id INTEGER, alliance_id INTEGER);
INSERT INTO squads VALUES (9,'hidden','Blacklist'), (2,'manual','Public'), (3,'hidden','Private');
INSERT INTO users VALUES (1,'A'), (2,'B'), (3,'C');
INSERT INTO squad_member VALUES (2,1,NULL,NULL), (3,1,NULL,NULL), (2,2,NULL,NULL), (2,3,NULL,NULL);
INSERT INTO roles VALUES (7),(8);
INSERT INTO squad_role VALUES (2,7),(9,8);
INSERT INTO role_user VALUES (7,1),(7,2),(7,3);
INSERT INTO refresh_tokens VALUES (1,10,NULL),(1,11,NULL),(2,20,NULL),(3,30,'2025-01-01');
INSERT INTO character_affiliations VALUES (11,101,201),(20,102,201),(30,101,201);
SQL);
$settingsMigration = require glob(__DIR__.'/../database/migrations/*.php')[1];
$_ENV['SEAT_HR_BLACKLIST_SQUAD_ID'] = '9';
$settingsMigration->up();
check(Blacklist::squadId() === 9, 'import existing hidden squad on upgrade');
unset($_ENV['SEAT_HR_BLACKLIST_SQUAD_ID']);
$settingsMigration->down();
$_ENV['SEAT_HR_BLACKLIST_SQUAD_ID'] = '0';
$settingsMigration->up();
check(Blacklist::squadId() === 0, 'fresh install has no selected squad');
SquadMember::observe(SquadMemberObserver::class);
Http::swap(new Factory());
Http::fake(['esi.evetech.net/*' => Http::response([
    'characters' => [['name' => 'A', 'id' => 10]],
    'corporations' => [['name' => 'B', 'id' => 101]],
    'alliances' => [['name' => 'C', 'id' => 201]],
    'stations' => [['name' => 'D', 'id' => 99]],
])]);
$targets = (new EveDirectory())->find('A');
check(array_column($targets, 'kind') === ['character', 'corporation', 'alliance'], 'ESI entity selection');

$service = new Blacklist();
$members = fn ($user) => DB::table('squad_member')->where('user_id', $user)->pluck('squad_id')->all();
invalid(fn () => $service->add($targets[0], 42, 'unconfigured'), 'squad');
check(DB::table('hr_blacklist')->count() === 0, 'unconfigured add leaves no entry');
$service->configure(9);
$service->add($targets[0], 42, 'pilot');
check($members(1) === [9] && $members(2) === [2], 'pilot replaces manual and hidden squads');
check(DB::table('role_user')->where('user_id', 1)->pluck('role_id')->all() === [8], 'SeAT pivot observer updates roles');
$service->add($targets[1], 42, 'corp');
$service->remove(1, 43, 'lift pilot');
check($members(1) === [9], 'linked alt corporation still matches');
$service->add($targets[2], 42, 'alliance');
$service->sync();
check($members(2) === [9] && $members(3) === [2], 'alliance sync is repeatable and ignores deleted links');
$service->remove(2, 43, 'lift corp');
$service->remove(3, 43, 'lift alliance');
check($members(1) === [] && $members(2) === [], 'no stale access restored');
check(DB::table('hr_blacklist')->whereNotNull('removed_at')->where('removed_by', 43)->count() === 3, 'removal history');

function hrRequest(string $section, int $id, array $data = []): Request
{
    $request = Request::create("/$section/$id", 'POST', $data);
    $route = (new Route('POST', '{section}/{id}', fn () => null))->bind($request);
    $request->setRouteResolver(fn () => $route);

    return $request;
}

function denied(callable $call, int $code, string $label): void
{
    try {
        $call();
    } catch (RuntimeException $e) {
        check($e->getCode() === $code, $label);
        return;
    }
    throw new RuntimeException($label);
}

$controller = new HrController();
foreach (['recruitment', 'recruitment', 'diplomacy'] as $i => $section) {
    DB::table('hr_tickets')->insert($targets[0] + [
        'section' => $section, 'author' => 42, 'subject' => 'Test', 'opsec' => $i === 1,
    ]);
}
$permissions = Gate::getFacadeRoot();
$permissions->permissions = ['global.hr_opsec'];
$private = hrRequest('recruitment', 1, ['action' => 'private', 'body' => 'Restricted']);
$controller->update($private);
check($controller->show($private)['notes']->count() === 1, 'OPSEC note visible to OPSEC');
$permissions->permissions = ['global.hr_recruitment'];
check($controller->show($private)['notes']->isEmpty(), 'basic recruitment hides private notes');
denied(fn () => $controller->update($private), 403, 'basic cannot add OPSEC notes');
denied(fn () => $controller->show(hrRequest('recruitment', 2)), 404, 'restricted ticket hidden');
denied(fn () => $controller->show(hrRequest('recruitment', 3)), 404, 'cross-section ticket hidden');
denied(fn () => $controller->show(hrRequest('diplomacy', 3)), 403, 'diplomacy permission required');
$permissions->permissions = ['global.hr_diplomacy'];
$add = hrRequest('diplomacy', 3, ['ticket' => 3, 'reason' => 'Incident']);
denied(fn () => $controller->add($add, $service), 403, 'diplomacy cannot bypass add permission');
$permissions->permissions[] = 'global.hr_blacklist_add';
$controller->add($add, $service);
check($members(1) === [9] && DB::table('hr_blacklist')->where('ticket_id', 3)->exists(), 'diplomacy escalation uses ticket target');
denied(fn () => $controller->remove($add, $service), 403, 'add does not grant removal');
foreach (['close', 'reopen'] as $action) {
    $controller->update(hrRequest('diplomacy', 3, ['action' => $action, 'body' => 'Reason']));
    check((bool) DB::table('hr_tickets')->find(3)->closed === ($action === 'close'), $action.' ticket');
}

function invalid(callable $action, string $field): void
{
    try {
        $action();
    } catch (ValidationException $error) {
        check(isset($error->errors()[$field]), "reject invalid $field");
        return;
    }
    throw new RuntimeException("Expected validation error for $field");
}

invalid(fn () => $controller->add($add, $service), 'reason');
check(DB::table('hr_blacklist')->where('active', true)->count() === 1, 'duplicate does not change history');
$session = new Illuminate\Session\Store('hr', new Illuminate\Session\ArraySessionHandler(10));
$search = hrRequest('diplomacy', 0, ['q' => 'A']);
$search->setLaravelSession($session);
check(count($controller->tickets($search)['results']) === 3, 'search results reach ticket form');
$open = hrRequest('diplomacy', 0, ['target' => 'character-10', 'subject' => 'Talks', 'body' => 'Initial contact']);
$open->setLaravelSession($session);
$controller->open($open);
check($controller->show(hrRequest('diplomacy', 4))['notes']->first()->body === 'Initial contact', 'open with initial interaction');
$open->merge(['target' => 'character-99']);
invalid(fn () => $controller->open($open), 'target');
$permissions->permissions = ['global.hr_blacklist_add'];
check($controller->entries(hrRequest('blacklist', 0))['entries'] === null, 'add-only user cannot read history');
$permissions->permissions = ['global.hr_blacklist_view'];
check($controller->entries(hrRequest('blacklist', 0))['entries']->total() === 4, 'viewer sees active and historical entries');
$settingsRequest = hrRequest('blacklist', 0, ['squad' => 3]);
check($controller->entries($settingsRequest)['settings'] === null, 'viewers cannot see hidden squad options');
denied(fn () => $controller->saveSettings($settingsRequest, $service), 403, 'only superusers may change squad');
$permissions->permissions[] = 'global.superuser';
$options = $controller->entries($settingsRequest)['settings'];
check($options['selected'] === 9 && $options['squads']->keys()->sort()->values()->all() === [3, 9], 'only hidden squads offered');
foreach ([2, 999] as $id) {
    invalid(fn () => $controller->saveSettings(hrRequest('blacklist', 0, ['squad' => $id]), $service), 'squad');
}
DB::table('squad_member')->insert(['squad_id' => 3, 'user_id' => 3]);
invalid(fn () => $controller->saveSettings($settingsRequest, $service), 'squad');
check(Blacklist::squadId() === 9 && $members(1) === [9] && count($members(3)) === 2, 'protect unrelated squad members');
DB::table('squad_member')->where('squad_id', 3)->delete();
$controller->saveSettings($settingsRequest, $service);
check(Blacklist::squadId() === 3 && $members(1) === [3], 'save moves active matches immediately');
DB::table('squad_member')->insert(['squad_id' => 2, 'user_id' => 1]);
(new Blacklist())->sync();
check($members(1) === [3], 'later sync uses saved selection');
$service->configure(9);
DB::table('squads')->where('id', 9)->update(['type' => 'auto']);
invalid(fn () => $service->remove(4, 42, 'unsafe squad'), 'squad');
check($members(1) === [9] && DB::table('hr_blacklist')->find(4)->active, 'invalid squad leaves state unchanged');

$router = new Illuminate\Routing\Router(new Dispatcher($app), $app);
Illuminate\Support\Facades\Route::swap($router);
require __DIR__.'/../src/routes.php';
$route = $router->getRoutes()->match(Request::create('/hr/recruitment/1'));
check($route->parameter('section') === 'recruitment' && in_array('auth', $route->middleware()), 'authenticated route binds correct section');
$compiler = new Illuminate\View\Compilers\BladeCompiler(new Illuminate\Filesystem\Filesystem(), sys_get_temp_dir());
foreach (glob(__DIR__.'/../resources/views/*.blade.php') as $view) {
    token_get_all($compiler->compileString(file_get_contents($view)), TOKEN_PARSE);
}
echo "PASS Blade templates compile\n";
$settingsMigration->down();
$migration->down();
