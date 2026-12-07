<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class IssueFormTest extends TestCase
{
    private const TOKEN_URL = 'https://api.github.com/app/installations/456/access_tokens';
    private const ISSUES_URL = 'https://api.github.com/repos/manager/private-repo/issues';
    private const ISSUE_URL = 'https://github.com/manager/private-repo/issues/42';

    private ?string $keyPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->keyPath !== null) {
            unlink($this->keyPath);
        }

        parent::tearDown();
    }

    public function test_form_displays_and_validates_before_calling_github(): void
    {
        Http::fake();

        $this->get('/')->assertOk()->assertSee('Report a problem')->assertSee('name="_token"', false);

        $this->from('/')->post('/issues', ['category' => 'Invalid'])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['title', 'description', 'category']);

        $this->get('/')->assertOk()->assertSee('The title field is required.');
        Http::assertNothingSent();
    }

    public function test_it_creates_and_displays_a_github_issue(): void
    {
        $publicKey = $this->configureApp();
        Http::fake([
            self::TOKEN_URL => Http::response(['token' => 'fake-installation-token'], 201),
            self::ISSUES_URL => Http::response(['number' => 42, 'html_url' => self::ISSUE_URL], 201),
        ]);

        $this->post('/issues', [
            'title' => 'Save button fails',
            'description' => "Clicked Save.\nThe page stalled.",
            'category' => 'Bug',
        ])->assertRedirect('/');

        $this->get('/')->assertOk()->assertSee('Issue created successfully')
            ->assertSee(self::ISSUE_URL)->assertSee('#42')->assertDontSee('fake-installation-token');

        Http::assertSent(function (Request $request) use ($publicKey): bool {
            if ($request->url() !== self::TOKEN_URL) {
                return false;
            }

            $authorization = $request->header('Authorization')[0];
            $this->assertStringStartsWith('Bearer ', $authorization);
            [$header, $claims, $signature] = explode('.', substr($authorization, 7));
            $decoded = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);
            $this->assertSame('123', $decoded['iss']);
            $this->assertSame(1, openssl_verify(
                $header.'.'.$claims,
                base64_decode(strtr($signature, '-_', '+/')),
                $publicKey,
                OPENSSL_ALGO_SHA256,
            ));

            return $request->method() === 'POST'
                && $request->data() === ['repositories' => ['private-repo'], 'permissions' => ['issues' => 'write']];
        });

        Http::assertSent(fn (Request $request) => $request->url() === self::ISSUES_URL
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer fake-installation-token')
            && $request->data() === ['title' => 'Save button fails', 'body' => "Category: Bug\n\nClicked Save.\nThe page stalled."]);
        Http::assertSentCount(2);
    }

    public function test_issue_api_failure_preserves_input_without_exposing_details(): void
    {
        $this->configureApp();
        Http::fake([
            self::TOKEN_URL => Http::response(['token' => 'fake-installation-token'], 201),
            self::ISSUES_URL => Http::response(['message' => 'Internal GitHub diagnostic'], 403),
        ]);

        $this->post('/issues', ['title' => 'Save button fails', 'description' => 'Clicked Save.'])
            ->assertRedirect('/')->assertSessionHasInput('title', 'Save button fails');

        $this->get('/')->assertOk()->assertSee('We couldn’t confirm')
            ->assertDontSee('Issue created successfully')->assertDontSee('Internal GitHub diagnostic');
        Http::assertSentCount(2);
    }

    public function test_token_api_failure_prevents_issue_creation(): void
    {
        $this->configureApp();
        Http::fake([self::TOKEN_URL => Http::response(['message' => 'Bad credentials'], 401)]);

        $this->post('/issues', ['title' => 'Save button fails', 'description' => 'Clicked Save.'])
            ->assertRedirect('/');

        $this->get('/')->assertOk()->assertSee('We couldn’t confirm')->assertDontSee('Bad credentials');
        Http::assertSentCount(1);
    }

    private function configureApp(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        $this->keyPath = tempnam(sys_get_temp_dir(), 'issue-test-key-');
        $this->assertTrue(openssl_pkey_export_to_file($key, $this->keyPath));

        config(['github' => [
            'owner' => 'manager',
            'repository' => 'private-repo',
            'app_id' => '123',
            'installation_id' => '456',
            'private_key_path' => $this->keyPath,
        ]]);

        return openssl_pkey_get_details($key)['key'];
    }
}
