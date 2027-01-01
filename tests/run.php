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
    public function user() { return DB::table('users')->find(42); }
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
$authorsMigration = require glob(__DIR__.'/../database/migrations/*.php')[2];
$authorsMigration->up();
$tagMigration = require glob(__DIR__.'/../database/migrations/*.php')[3];
$tagMigration->up();
DB::unprepared(<<<'SQL'
CREATE TABLE global_settings (name TEXT PRIMARY KEY, value TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE squads (id INTEGER PRIMARY KEY, type TEXT, name TEXT);
CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, main_character_id INTEGER);
CREATE TABLE character_infos (character_id INTEGER PRIMARY KEY, name TEXT);
INSERT INTO character_infos VALUES (10,'A'),(11,'Alt'),(20,'B'),(30,'Expired');
CREATE TABLE squad_member (squad_id INTEGER, user_id INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY(squad_id,user_id));
CREATE TABLE squad_role (squad_id INTEGER, role_id INTEGER);
CREATE TABLE roles (id INTEGER PRIMARY KEY);
CREATE TABLE role_user (role_id INTEGER, user_id INTEGER);
CREATE TABLE refresh_tokens (user_id INTEGER, character_id INTEGER, deleted_at TEXT);
CREATE TABLE character_affiliations (character_id INTEGER, corporation_id INTEGER, alliance_id INTEGER);
INSERT INTO squads VALUES (9,'hidden','Blacklist'), (2,'manual','Public'), (3,'hidden','Private');
INSERT INTO users VALUES (1,'A',10), (2,'B',20), (3,'C',30), (42,'Diplomat',420);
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
Http::preventStrayRequests();
Http::fake([
    'esi.evetech.net/latest/characters/10/' => Http::response([
        'corporation_id' => 101, 'alliance_id' => 201, 'security_status' => 0, 'birthday' => '2015-01-02T01:23:45Z',
    ]),
    'esi.evetech.net/latest/characters/20/' => Http::response([], 503),
    'esi.evetech.net/latest/corporations/101/' => Http::response(['member_count' => 1234, 'alliance_id' => 201]),
    'esi.evetech.net/latest/universe/names/' => Http::response([
        ['id' => 101, 'name' => 'Star Corp'], ['id' => 201, 'name' => 'Star Alliance'],
    ]),
    'esi.evetech.net/latest/universe/ids/' => Http::response([
        'characters' => [['name' => 'A', 'id' => 10]],
        'corporations' => [['name' => 'B', 'id' => 101]],
        'alliances' => [['name' => 'C', 'id' => 201]],
        'stations' => [['name' => 'D', 'id' => 99]],
    ]),
]);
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
$results = $controller->tickets($search)['results'];
check(count($results) === 3, 'search results reach ticket form');
check($results['character-10']['affiliations'] === ['Corporation' => 'Star Corp', 'Alliance' => 'Star Alliance'], 'pilot affiliations');
check($results['corporation-101']['members'] === 1234 && $results['corporation-101']['affiliations']['Alliance'] === 'Star Alliance', 'corporation profile');
check($results['character-10']['linked'] === null, 'ordinary roles receive no account links');
$permissions->permissions[] = 'global.hr_opsec';
check($controller->tickets($search)['results']['character-10']['linked']->has(11), 'OPSEC can see links');
array_pop($permissions->permissions);
$permissions->permissions[] = 'global.hr_linked_characters';
$profiles = $controller->tickets($search)['results'];
check($profiles['character-10']['linked']->all() === [11 => 'Alt'], 'other characters on same account');
check($profiles['corporation-101']['linked']->all() === [11 => 'Alt'], 'corporation excludes deleted tokens');
check($profiles['alliance-201']['linked']->all() === [11 => 'Alt', 20 => 'B'], 'local alliance members');
check($session->get('hr.lookup')['character-10'] === $targets[0], 'only identity stored in session');
$degraded = (new EveDirectory())->profiles([['kind' => 'character', 'entity_id' => 20, 'name' => 'B']]);
check(!$degraded[0]['available'] && $degraded[0]['name'] === 'B', 'profile failure preserves search result');
$tagController = new Clarynaa\Hr\DiplomacyTags();
$tagController->save(hrRequest('diplomacy', 0, ['name' => 'Trade', 'color' => 'primary']));
$tagController->save(hrRequest('diplomacy', 0, ['name' => '  Follow   up ', 'color' => 'danger']));
$catalog = Clarynaa\Hr\DiplomacyTags::all();
check($catalog->pluck('name')->all() === ['Follow up', 'Trade'], 'define reusable sorted tags');
invalid(fn () => $tagController->save(hrRequest('diplomacy', 0, ['name' => 'trade', 'color' => 'info'])), 'name');
invalid(fn () => $tagController->save(hrRequest('diplomacy', 0, ['name' => 'Test', 'color' => 'invalid'])), 'color');
$open = hrRequest('diplomacy', 0, ['target' => 'character-10', 'subject' => 'Talks', 'body' => 'Initial contact', 'tags' => ['1', '2']]);
$open->setLaravelSession($session);
$controller->open($open);
check($controller->show(hrRequest('diplomacy', 4))['notes']->first()->body === 'Initial contact', 'open with initial interaction');
DB::table('users')->where('id', 42)->update(['name' => 'Renamed', 'main_character_id' => 421]);
$note = $controller->show(hrRequest('diplomacy', 4))['notes']->first();
check($note->author === 42 && $note->author_name === 'Diplomat' && $note->author_character_id === 420, 'note preserves original signed-in profile');
DB::table('hr_notes')->insert(['ticket_id' => 4, 'author' => 42, 'body' => 'Legacy', 'created_at' => now()]);
$legacy = $controller->show(hrRequest('diplomacy', 4))['notes']->last();
check($legacy->author_name === null && $legacy->current_name === 'Renamed' && $legacy->current_character_id === 421, 'legacy note resolves current profile');
$detail = $controller->show(hrRequest('diplomacy', 4));
check(count($detail['selected']) === 2, 'open with multiple tags');
$open->merge(['tags' => [999]]);
invalid(fn () => $controller->open($open), 'tags');
check(DB::table('hr_tickets')->count() === 4, 'invalid tag rolls back ticket creation');
$tagController->assign(hrRequest('diplomacy', 3, ['tags' => [1]]));
$filtered = $controller->tickets(hrRequest('diplomacy', 0, ['tag' => 2]));
check($filtered['tickets']->pluck('id')->all() === [4] && count($filtered['assigned'][4]) === 2, 'filter shows only matching tickets with all their tags');
denied(fn () => $tagController->assign(hrRequest('diplomacy', 1, ['tags' => [1]])), 404, 'cannot tag a recruitment ticket');
invalid(fn () => $tagController->assign(hrRequest('diplomacy', 3, ['tags' => [999]])), 'tags');
check($controller->show(hrRequest('diplomacy', 3))['selected'] === [1], 'invalid reassignment preserves existing tags');
$edit = hrRequest('diplomacy', 0, ['name' => 'Trade & aid', 'color' => 'success']);
$edit->route()->setParameter('tag', 1);
$tagController->save($edit);
check($controller->show(hrRequest('diplomacy', 4))['tags'][1]->name === 'Trade & aid', 'rename shared tag');
invalid(fn () => $tagController->delete($edit), 'tag');
$tagController->assign(hrRequest('diplomacy', 3));
$tagController->assign(hrRequest('diplomacy', 4, ['tags' => [2]]));
check($controller->show(hrRequest('diplomacy', 3))['selected'] === [], 'clear tags');
$tagController->delete($edit);
check(Clarynaa\Hr\DiplomacyTags::all()->keys()->all() === [2], 'delete unused tag');
$permissions->permissions = ['global.hr_recruitment'];
check($controller->tickets(hrRequest('recruitment', 0))['tags']->isEmpty(), 'recruitment cannot see diplomacy tags');
denied(fn () => $tagController->assign(hrRequest('diplomacy', 3)), 403, 'assignment requires diplomacy access');
denied(fn () => $tagController->save($edit), 403, 'definition requires diplomacy access');
denied(fn () => $tagController->delete($edit), 403, 'deletion requires diplomacy access');
$permissions->permissions = ['global.hr_diplomacy'];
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
$files = new Illuminate\Filesystem\Filesystem();
$engines = new Illuminate\View\Engines\EngineResolver();
$engines->register('blade', fn () => new Illuminate\View\Engines\CompilerEngine($compiler, $files));
$views = new Illuminate\View\Factory($engines,
    new Illuminate\View\FileViewFinder($files, [__DIR__.'/../resources/views']), new Dispatcher($app));
$views->share('__env', $views);
$router->get('characters/{character}/sheet', fn () => null)->name('seatcore::character.view.sheet');
$router->getRoutes()->refreshNameLookups();
$app['url'] = new Illuminate\Routing\UrlGenerator($router->getRoutes(), Request::create('https://seat.test/'));
$html = $views->make('target', ['results' => $profiles])->render();
check(str_contains($html, 'characters/10/portrait') && str_contains($html, 'Star Corp') &&
    str_contains($html, 'Star Alliance'), 'pilot image and named affiliations rendered');
check(str_contains($html, 'Born 2015-01-02') && str_contains($html, 'Security status · 0.00'), 'pilot date and zero security status');
check(str_contains($html, 'corporations/101/logo') && str_contains($html, '1,234') &&
    str_contains($html, 'alliances/201/logo'), 'organization logos and member count rendered');
check(str_contains($html, 'characters/11/portrait') &&
    !str_contains($views->make('target', compact('results'))->render(), 'characters/11/portrait'),
    'linked portraits only appear for authorized staff');
$byline = $views->make('author', ['characterId' => 420, 'displayName' => 'A & B'])->render();
check(str_contains($byline, 'A &amp; B') && str_contains($byline, 'characters/420/portrait'), 'escaped profile name and main portrait');
check(str_contains($html, 'href="https://seat.test/characters/11/sheet"'), 'linked character opens local SeAT profile');
check(str_contains($byline, 'href="https://seat.test/characters/420/sheet"') &&
    trim(strip_tags($byline)) === 'A &amp; B', 'byline links to character sheet without a visible account number');
foreach (['Admin', null] as $name) {
    $plain = $views->make('author', ['characterId' => null, 'displayName' => $name])->render();
    check(!str_contains($plain, 'href=') && trim(strip_tags($plain)) === ($name ?? 'Unknown user'),
        'plain byline without a character for '.($name ?? 'deleted account'));
}
$tagData = ['tags' => $catalog, 'selected' => [2]];
$picker = $views->make('tag-picker', $tagData)->render();
check(substr_count($picker, 'checked') === 1 && str_contains($picker, 'Follow up'), 'tag editor marks selected tag');
$badges = $views->make('tag-badges', $tagData)->render();
check(str_contains($badges, '/hr/diplomacy?tag=2') && !str_contains($badges, 'Trade'), 'assigned badge links to filtered list');
$app['session'] = $session;
$session->regenerateToken();
$views->addNamespace('hr', __DIR__.'/../resources/views');
$manager = $views->make('tag-manager', ['tags' => $catalog, 'errors' => new Illuminate\Support\MessageBag()])->render();
check(substr_count($manager, 'name="_token"') === 5 && str_contains($manager, 'value="Trade"') &&
    str_contains($manager, '/hr/diplomacy/tags/2/delete'), 'tag manager renders protected create, edit and delete forms');
foreach (['tags' => 'create', 'tags/2' => 'edit', 'tags/2/delete' => 'delete', '3/tags' => 'assign'] as $path => $action) {
    $matched = $router->getRoutes()->match(Request::create('/hr/diplomacy/'.$path, 'POST'));
    check($matched->getName() === 'hr.diplomacy.tags.'.$action && in_array('auth', $matched->middleware()),
        "authenticated tag $action route");
}
$tagMigration->down();
$authorsMigration->down();
$settingsMigration->down();
$migration->down();
