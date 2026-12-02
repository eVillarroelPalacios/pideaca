<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackSiteVisit;
use App\Models\Module;
use App\Models\Page;
use App\Models\SiteVisit;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SiteVisitsStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_middleware_registra_una_sola_visita_por_ip_y_dia(): void
    {
        $middleware = new TrackSiteVisit;
        $next = fn ($request) => response('ok');

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_USER_AGENT' => 'QA-Browser/1.0',
        ]);

        $middleware->handle($request, $next);
        $middleware->handle($request, $next);

        $this->assertDatabaseCount('site_visits', 1);
        $this->assertSame(hash('sha256', '203.0.113.9'), (string) SiteVisit::first()->ip_hash);
        $this->assertSame(today()->toDateString(), SiteVisit::first()->visited_on->toDateString());
    }

    public function test_middleware_ignora_bots_y_rutas_que_no_son_landing(): void
    {
        $middleware = new TrackSiteVisit;
        $next = fn ($request) => response('ok');

        $bot = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_USER_AGENT' => 'Googlebot/2.1 (+http://www.google.com/bot.html)',
        ]);
        $middleware->handle($bot, $next);

        $other = Request::create('/delivery', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.11',
            'HTTP_USER_AGENT' => 'QA-Browser/1.0',
        ]);
        $middleware->handle($other, $next);

        $this->assertDatabaseCount('site_visits', 0);
    }

    public function test_dashboard_envia_stats_reales_con_la_pagina_asignada(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        $sixDaysAgo = today()->subDays(6)->toDateString();
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->makeVisit($ip, 'MX', 'México', today()->toDateString());
        }
        foreach (['10.0.0.4', '10.0.0.5'] as $ip) {
            $this->makeVisit($ip, 'AR', 'Argentina', today()->toDateString());
        }
        $this->makeVisit('10.0.0.6', 'ES', 'España', $sixDaysAgo);

        $response = $this->actingAs($user)->get('/');
        $response->assertOk();

        $stats = $response->original->getData()['visitStats'];
        $this->assertSame(6, $stats['total']);
        $this->assertSame(5, $stats['today']);
        $this->assertSame(3, $stats['dailyAvg']);

        $d7 = $stats['ranges']['d7']['countries'];
        $this->assertSame(['MX', 'AR', 'ES'], array_column($d7, 'code'));
        $this->assertSame([50, 33, 17], array_column($d7, 'pct'));
        $this->assertSame('🇲🇽', $d7[0]['flag']);
        $this->assertSame(2, $d7[0]['dailyAvg']);

        $this->assertCount(7, $stats['ranges']['d7']['days']);
        $this->assertSame(1, $stats['ranges']['d7']['days'][0]['visits']);
        $this->assertSame(5, $stats['ranges']['d7']['days'][6]['visits']);
        $this->assertCount(1, $stats['ranges']['today']['days']);
        $this->assertCount(30, $stats['ranges']['d30']['days']);
        $this->assertSame(['MX', 'AR'], array_column($stats['ranges']['today']['countries'], 'code'));
    }

    public function test_top10_agrupa_por_pais_e_ip_ordenado_sin_otros(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        // Misma IP en dias distintos = filas separadas que se agrupan.
        $this->makeVisit('200.1.1.1', 'AR', 'Argentina', today()->toDateString());
        $this->makeVisit('200.1.1.1', 'AR', 'Argentina', today()->subDay()->toDateString());
        $this->makeVisit('200.1.1.1', 'AR', 'Argentina', today()->subDays(2)->toDateString());
        $this->makeVisit('200.1.1.2', 'AR', 'Argentina', today()->toDateString());
        $this->makeVisit('200.1.1.2', 'AR', 'Argentina', today()->subDay()->toDateString());
        $this->makeVisit('200.2.2.2', 'ES', 'España', today()->toDateString());
        // Fuera del rango d7: no cuenta.
        $this->makeVisit('200.3.3.3', 'MX', 'México', today()->subDays(20)->toDateString());

        $response = $this->actingAs($user)->get('/');
        $stats = $response->original->getData()['visitStats'];
        $top = $stats['ranges']['d7']['top'];

        // 6 visitas en rango: 3 + 2 + 1.
        $this->assertSame(['200.1.1.1', '200.1.1.2', '200.2.2.2'], array_column($top, 'ip'));
        $this->assertSame(['AR', 'AR', 'ES'], array_column($top, 'code'));
        $this->assertEqualsWithDelta([50.0, 33.3, 16.7], array_column($top, 'pct'), 0.01);
        $this->assertSame('🇦🇷', $top[0]['flag']);
        $this->assertSame('Argentina', $top[0]['name']);
        $this->assertFalse(collect($top)->contains(fn ($t) => ($t['name'] ?? '') === 'Otros'));

        // El rango "today" solo trae lo de hoy.
        $this->assertCount(3, $stats['ranges']['today']['top']);

        // El mock viejo (MX de hace 20 dias) no entra en d7 pero si en d30.
        $this->assertContains('MX', array_column($stats['ranges']['d30']['top'], 'code'));
    }

    public function test_top10_limita_a_diez_filas(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        for ($i = 1; $i <= 12; $i++) {
            $this->makeVisit("10.9.0.$i", 'AR', 'Argentina', today()->toDateString());
        }

        $response = $this->actingAs($user)->get('/');
        $top = $response->original->getData()['visitStats']['ranges']['d7']['top'];

        $this->assertCount(10, $top);
    }

    public function test_top_vacio_sin_visitas(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        $response = $this->actingAs($user)->get('/');
        $stats = $response->original->getData()['visitStats'];

        $this->assertSame([], $stats['ranges']['today']['top']);
        $this->assertSame([], $stats['ranges']['d7']['top']);
    }

    public function test_api_incluye_top_sin_romper_countries(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        $this->makeVisit('10.2.0.1', 'AR', 'Argentina', today()->toDateString());

        $data = $this->actingAs($user, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertOk()
            ->json('data');

        // Compatibilidad movil: countries intacto + top aditivo.
        $this->assertSame(['AR'], array_column($data['ranges']['d7']['countries'], 'code'));
        $this->assertSame('10.2.0.1', $data['ranges']['d7']['top'][0]['ip']);
        $this->assertEqualsWithDelta(100.0, (float) $data['ranges']['d7']['top'][0]['pct'], 0.01);
    }

    public function test_top_resuelve_nombres_y_etiqueta_local(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        // Sin pais: IP local -> "Local"; IP publica desconocida -> "Otros".
        $this->makeVisit('127.0.0.1', '', '', today()->toDateString());
        $this->makeVisit('203.0.113.9', '', '', today()->toDateString());
        // Codigo sin nombre guardado: usa el mapa en español.
        $this->makeVisit('8.8.8.8', 'US', '', today()->toDateString());

        $top = $this->actingAs($user)->get('/')
            ->original->getData()['visitStats']['ranges']['today']['top'];

        $byIp = [];
        foreach ($top as $row) {
            $byIp[$row['ip']] = $row['name'];
        }

        $this->assertSame('Local', $byIp['127.0.0.1']);
        $this->assertSame('Otros', $byIp['203.0.113.9']);
        $this->assertSame('Estados Unidos', $byIp['8.8.8.8']);
    }

    public function test_dashboard_no_calcula_stats_sin_la_pagina(): void
    {
        $user = $this->makeUser('Cliente');

        $response = $this->actingAs($user)->get('/');
        $response->assertOk();

        $this->assertNull($response->original->getData()['visitStats'] ?? null);
    }

    public function test_api_rechaza_stats_sin_token(): void
    {
        $this->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertStatus(401);
    }

    public function test_api_rechaza_stats_sin_la_pagina(): void
    {
        $user = $this->makeUser('Cliente');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertStatus(403);
    }

    public function test_api_devuelve_stats_reales_con_la_pagina_asignada(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->consultsPage()->id]);

        $this->makeVisit('10.1.0.1', 'MX', 'México', today()->toDateString());
        $this->makeVisit('10.1.0.2', 'AR', 'Argentina', today()->toDateString());

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertSame(2, $data['total']);
        $this->assertSame(2, $data['today']);
        $this->assertSame(['MX', 'AR'], array_column($data['ranges']['d7']['countries'], 'code'));
        $this->assertSame([50, 50], array_column($data['ranges']['d7']['countries'], 'pct'));
        $this->assertCount(7, $data['ranges']['d7']['days']);
    }

    private function makeVisit(string $ip, string $code, string $name, string $day): SiteVisit
    {
        return SiteVisit::create([
            'ip_hash' => hash('sha256', $ip.$day),
            'visited_on' => $day,
            'ip' => $ip,
            'country_code' => $code,
            'country_name' => $name,
            'user_agent' => 'QA-Browser/1.0',
        ]);
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' Visitas',
            'email' => strtolower($type).'-'.uniqid().'@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function consultsPage(): Page
    {
        $module = Module::firstOrCreate(['description' => 'Administrar']);

        return Page::firstOrCreate(
            ['url' => 'consultas-sugerencias'],
            ['description' => 'Consultas y sugerencias', 'module_id' => $module->id],
        );
    }
}
