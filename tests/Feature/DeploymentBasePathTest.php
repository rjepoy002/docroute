<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeploymentBasePathTest extends TestCase
{
    use RefreshDatabase;

    public static function deployments(): array
    {
        return [
            'domain root' => ['https://docroute.example.test', ''],
            'Apache subdirectory' => ['http://localhost', '/docroute-v2'],
        ];
    }

    private function mounted(string $host, string $base, string $method, string $path, array $data = [], bool $json = false): TestResponse
    {
        $server = [
            'SCRIPT_NAME' => $base.'/index.php',
            'PHP_SELF' => $base.'/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ];
        $response = $json
            ? $this->withServerVariables($server)->json($method, $host.$base.$path, $data)
            : $this->call($method, $host.$base.$path, $data, [], [], $server);
        $this->assertSame($base, request()->getBaseUrl());

        return $response;
    }

    private function users(): array
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);

        return User::factory()->count(2)->create(['department_id' => $department->id])->all();
    }

    private function send(User $sender, User $recipient): Document
    {
        return app(DocumentWorkflow::class)->create($sender, [
            'title' => 'Office memo', 'recipient_id' => $recipient->id, 'department_id' => $recipient->department_id,
        ]);
    }

    private function links(TestResponse $response): \DOMXPath
    {
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($html);
    }

    #[DataProvider('deployments')]
    public function test_bulk_navigation_retains_the_base_path_and_validated_list_state(string $host, string $base): void
    {
        [$sender, $recipient] = $this->users();
        $first = $this->send($sender, $recipient);
        foreach (range(1, 10) as $index) {
            $this->send($sender, $recipient);
        }
        $this->actingAs($recipient);
        $search = '?search=memo&status=pending&sort=activity&per_page=10';
        $page = '/documents/incoming'.$search.'&page=2';
        $context = $base.$page;
        $absolute = $host.$context;
        $return = '?return_to='.rawurlencode($context);
        $list = $this->mounted($host, $base, 'GET', $page)->assertOk();
        $list->assertSee('href="'.$host.$base.'/documents/incoming"', false)
            ->assertSee('action="'.$host.$base.'/documents/incoming"', false)
            ->assertSee('data-endpoint="'.e($host.$base.'/documents/bulk-receive'.$return).'"', false)
            ->assertSee('data-endpoint="'.e($host.$base.'/documents/bulk-decline'.$return).'"', false)
            ->assertSee(e($host.$base.'/documents/incoming'.$search.'&page=1'), false)
            ->assertSee('value="activity" selected', false)
            ->assertSee(e($host.$base.'/documents/incoming?sort=activity&per_page=10&search=memo'), false)
            ->assertSee('aria-controls="application-sidebar"', false);
        $refresh = $this->links($list)->evaluate('string(//a[@data-list-refresh]/@href)');
        $this->assertStringStartsWith($host.$base.'/documents/incoming?', $refresh);
        parse_str(parse_url($refresh, PHP_URL_QUERY), $refreshQuery);
        parse_str(parse_url($absolute, PHP_URL_QUERY), $expectedQuery);
        $this->assertEquals($expectedQuery, $refreshQuery);

        $token = "native:{$first->id}:route:{$first->current_route_id}";
        $this->mounted($host, $base, 'POST', '/documents/bulk-receive'.$return, ['documents' => [$token]], true)
            ->assertOk()->assertJsonPath('redirect', $absolute);
        $this->mounted($host, $base, 'GET', $page)->assertHeader('Location', $host.$base.'/documents/incoming'.$search.'&page=1');
        $forward = $this->send($sender, $recipient);
        $workflow = app(DocumentWorkflow::class);
        $workflow->transition($recipient, $forward, 'receive', ['route_id' => $forward->current_route_id]);
        $this->mounted($host, $base, 'POST', '/documents/bulk-forward'.$return, [
            'documents' => ["native:{$forward->id}:route:{$forward->current_route_id}"],
            'department_id' => $sender->department_id, 'recipient_id' => $sender->id,
        ], true)->assertOk()->assertJsonPath('redirect', $absolute);
        $this->mounted($host, $base, 'POST', '/documents/bulk-close'.$return, ['documents' => [$token]], true)
            ->assertOk()->assertJsonPath('redirect', $absolute);
        $decline = $this->send($sender, $recipient);
        $this->mounted($host, $base, 'POST', '/documents/bulk-decline'.$return, [
            'documents' => ["native:{$decline->id}:route:{$decline->current_route_id}"], 'reason' => 'Please revise.',
        ])->assertHeader('Location', $absolute);

        foreach (['https://outside.example/documents/incoming', '//outside.example/documents/incoming',
            $base.'/documents/outgoing', $base.'/documents/incoming?sort=invalid', $base.'/admin/users'] as $invalid) {
            $this->mounted($host, $base, 'POST', '/documents/bulk-receive?return_to='.rawurlencode($invalid), ['documents' => [$token]], true)
                ->assertOk()->assertJsonPath('redirect', $host.$base.'/documents/incoming');
        }
    }

    #[DataProvider('deployments')]
    public function test_tracking_and_individual_routes_preserve_the_mounted_context(string $host, string $base): void
    {
        [$sender, $recipient] = $this->users();
        $document = $this->send($sender, $recipient);
        $declined = $this->send($sender, $recipient);
        $context = $base.'/documents/incoming?search=memo&sort=oldest&per_page=10&page=1';
        $return = '?return_to='.rawurlencode($context);
        $tracking = '/documents/'.$document->id;
        $expected = $host.$base.$tracking.$return;
        $this->actingAs($recipient);
        $page = $this->mounted($host, $base, 'GET', $tracking.$return)->assertOk()->assertSee('href="'.e($context).'"', false);
        $this->assertSame($host.$base.'/documents/incoming',
            $this->links($page)->evaluate('string(//aside[@id="application-sidebar"]//a[@aria-current="location"]/@href)'));
        $this->mounted($host, $base, 'PUT', $tracking.'/receive'.$return, ['route_id' => $document->current_route_id])
            ->assertHeader('Location', $expected);
        $this->mounted($host, $base, 'PUT', '/documents/'.$declined->id.'/decline'.$return, [
            'route_id' => $declined->current_route_id, 'reason' => 'Please revise.',
        ])->assertHeader('Location', $host.$base.'/documents/'.$declined->id.$return);
        $this->mounted($host, $base, 'PUT', $tracking.'/forward'.$return, [
            'route_id' => $document->current_route_id, 'department_id' => $sender->department_id, 'recipient_id' => $sender->id,
        ])->assertHeader('Location', $expected);
        $this->actingAs($sender);
        $routeId = $document->fresh()->current_route_id;
        $this->mounted($host, $base, 'PUT', $tracking.'/receive', ['route_id' => $routeId]);
        $this->mounted($host, $base, 'PUT', $tracking.'/close'.$return, ['route_id' => $routeId])->assertHeader('Location', $expected);
        $create = $this->mounted($host, $base, 'POST', '/documents', [
            'title' => 'New mounted memo', 'department_id' => $recipient->department_id, 'recipient_id' => $recipient->id,
        ], true);
        $create->assertOk()->assertJsonPath('redirect', $host.$base.'/documents/'.Document::where('title', 'New mounted memo')->sole()->id);
    }

    #[DataProvider('deployments')]
    public function test_authentication_redirects_use_the_mounted_root(string $host, string $base): void
    {
        [$user] = $this->users();
        $this->mounted($host, $base, 'GET', '/documents/incoming')->assertHeader('Location', $host.$base.'/login');
        $this->mounted($host, $base, 'POST', '/login', ['identifier' => $user->email, 'password' => 'password'])
            ->assertHeader('Location', $host.$base.'/documents/incoming');
        $this->mounted($host, $base, 'POST', '/logout')->assertHeader('Location', $host.$base);
        $this->mounted($host, $base, 'POST', '/login', ['identifier' => $user->email, 'password' => 'password'])
            ->assertHeader('Location', $host.$base.'/dashboard');
    }

    #[DataProvider('deployments')]
    public function test_old_unseen_bookmarks_redirect_to_mounted_incoming_with_valid_list_parameters(string $host, string $base): void
    {
        [$user] = $this->users();
        $this->actingAs($user);
        $parameters = '?search=memo&priority=High&sort=unseen_first&per_page=10&page=2';
        $this->mounted($host, $base, 'GET', '/documents/unseen'.$parameters.'&return_to=//outside.example')
            ->assertHeader('Location', $host.$base.'/documents/incoming'.$parameters);
        $this->mounted($host, $base, 'GET', '/documents/unseen?sort=invalid')
            ->assertHeader('Location', $host.$base.'/documents/incoming');
    }

    #[DataProvider('deployments')]
    public function test_historical_redirect_and_tracking_links_retain_the_mounted_route(string $host, string $base): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        DB::table('legacy_users')->insert([
            'id' => 1, 'name' => 'Historical author', 'fname' => 'Historical', 'mname' => '', 'lname' => 'Author',
            'designation' => 'Clerk', 'department' => 'OPS', 'username' => 'legacy-author', 'isgroup' => 0,
        ]);
        DB::table('legacy_documents')->insert([
            'id' => 1, 'id_track' => 'LEGACY-1', 'title' => 'Historical memo', 'description' => '',
            'author' => 1, 'datecreated' => '2024-01-01', 'status' => 'closed', 'tracking_conflict' => false,
        ]);
        $id = DB::table('documents')->insertGetId([
            'legacy_document_id' => 1, 'legacy_state' => 'closed', 'tracking_number' => 'LEGACY-1',
            'title' => 'Historical memo', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin);
        $parameters = '?search=Historical&status=closed&sort=oldest&per_page=10&page=1';
        $context = $base.'/documents'.$parameters;
        $tracking = '/documents/'.$id.'?return_to='.rawurlencode($context);
        $this->mounted($host, $base, 'GET', '/documents/historical'.$parameters.'&return_to=//outside.example')
            ->assertRedirect($host.$context);
        $this->mounted($host, $base, 'GET', '/documents/historical?sort=unseen_first')
            ->assertRedirect($host.$base.'/documents');
        $this->mounted($host, $base, 'GET', '/documents'.$parameters)->assertOk()->assertSee($host.$base.$tracking);
        $bookmarkedTracking = '/documents/'.$id.'?return_to='.rawurlencode($base.'/documents/historical'.$parameters);
        $this->mounted($host, $base, 'GET', $bookmarkedTracking)->assertOk()->assertSee('href="'.e($context).'"', false);
        $this->actingAs(User::factory()->create());
        $this->mounted($host, $base, 'GET', '/documents'.$parameters)->assertOk()->assertSee($host.$base.$tracking);
        $this->mounted($host, $base, 'GET', $bookmarkedTracking)->assertOk()
            ->assertViewHas('registryOnly', true)->assertSee('href="'.e($context).'"', false);
    }
}
