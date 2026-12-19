<?php
// Model Context Protocol server (Streamable HTTP, JSON responses) for AI agents.
define('PC_NO_SESSION', true);
require_once __DIR__ . '/lib/agent.php';

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== MAIL_HOST) json_response(['error' => 'Origin not allowed'], 403);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); json_response(['error' => 'Use POST'], 405); }
$key = agent_key();
$msg = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($msg) || !isset($msg['method'])) json_response(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']], 400);
if (!array_key_exists('id', $msg)) { http_response_code(202); exit; }

$id = $msg['id'];
$params = (array)($msg['params'] ?? []);
$reply = fn(array $result) => json_response(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);

switch ($msg['method']) {
    case 'initialize':
        $versions = ['2025-06-18', '2025-03-26', '2024-11-05'];
        $v = in_array($params['protocolVersion'] ?? '', $versions, true) ? $params['protocolVersion'] : $versions[0];
        $reply(['protocolVersion' => $v, 'capabilities' => ['tools' => new stdClass()], 'serverInfo' => ['name' => 'postcoral', 'version' => PC_VERSION]]);
    case 'ping':
        json_response(['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()]);
    case 'tools/list':
        $tools = [];
        foreach (agent_tools() as $name => [$scope, , $desc, $props, $required]) {
            if (!in_array($scope, $key['scopes'], true)) continue;
            $tools[] = ['name' => $name, 'description' => $desc, 'inputSchema' => ['type' => 'object', 'properties' => (object)$props, 'required' => $required]];
        }
        $reply(['tools' => $tools]);
    case 'tools/call':
        $name = (string)($params['name'] ?? '');
        $tool = agent_tools()[$name] ?? null;
        if (!$tool) json_response(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32602, 'message' => 'Unknown tool']]);
        try {
            $out = agent_run($tool, (array)($params['arguments'] ?? []), $key, $name);
            $reply(['content' => [['type' => 'text', 'text' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]], 'isError' => false]);
        } catch (PcError $e) {
            $reply(['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        }
    default:
        json_response(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found']]);
}
