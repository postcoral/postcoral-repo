<?php
// REST API for n8n, Activepieces, Zapier, Make and scripts.
// Header: Authorization: Bearer pc_...   Call: /v1.php?do=list_domains
define('PC_NO_SESSION', true);
require_once __DIR__ . '/lib/agent.php';

$key = agent_key();
$name = (string)($_GET['do'] ?? '');
$tool = agent_tools()[$name] ?? null;
if (!$tool) json_response(['error' => 'Unknown action', 'actions' => array_keys(agent_tools())], 404);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($tool[1] && $method !== 'POST') json_response(['error' => 'Use POST for this action'], 405);
$args = $method === 'POST' ? (json_decode(file_get_contents('php://input') ?: '', true) ?: $_POST) : $_GET;
try {
    json_response(['data' => agent_run($tool, $args, $key, $name)]);
} catch (PcError $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('postcoral v1: ' . $e->getMessage());
    json_response(['error' => 'Server error'], 500);
}
