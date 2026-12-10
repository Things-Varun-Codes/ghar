<?php

namespace Tests\Feature\Mcp;

use Tests\TestCase;

/** With MCP_ENABLED off, nothing an assistant could reach exists. */
class McpOffTest extends TestCase
{
    protected function setUp(): void
    {
        $this->setMcpEnv('false');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->setMcpEnv('true');
    }

    private function setMcpEnv(string $value): void
    {
        $_SERVER['MCP_ENABLED'] = $_ENV['MCP_ENABLED'] = $value;
        putenv("MCP_ENABLED={$value}");
    }

    public function test_the_mcp_and_oauth_routes_are_absent(): void
    {
        $this->assertFalse(config('mcp.enabled'));

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertNotFound();
        $this->getJson('/.well-known/oauth-protected-resource')->assertNotFound();
        $this->getJson('/.well-known/oauth-authorization-server')->assertNotFound();
        $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb']])->assertNotFound();
        $this->get('/oauth/authorize')->assertNotFound();
        $this->postJson('/oauth/token')->assertNotFound();
    }
}
