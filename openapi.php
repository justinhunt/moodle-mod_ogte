<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * OpenAPI spec generation for the OGTE REST facade.
 *
 * Emits an OpenAPI 3.1 document describing the OGTE MCP service's functions as they are
 * exposed by the clean REST facade (rest.php): one POST operation per function, at
 * /<function-without-mod_ogte-prefix>, taking the function's arguments as a JSON body and
 * authenticated with an X-API-Key header. Consumable by standard REST clients (ChatGPT
 * custom GPT Actions, MCP servers), unlike Moodle's native server.php shape.
 *
 * The operation set, naming and schemas all come from \mod_ogte\local\mcp\facade, which is
 * shared with the rest.php and mcp.php front-ends, so they cannot drift.
 *
 * @package mod_ogte
 *
 * @copyright  2026 Justin Hunt (poodllsupport@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
use mod_ogte\local\mcp\facade;

define('NO_DEBUG_DISPLAY', true);
define('NO_MOODLE_COOKIES', true);
define('AJAX_SCRIPT', true);
define('READ_ONLY_SESSION', true);

require(dirname(__FILE__, 3) . '/config.php');

header('Content-Type: application/json; charset=utf-8');

// The clean facade base URL: the dispatcher script, which appends /<function>.
$facadebase = $CFG->wwwroot . '/mod/ogte/rest.php';

$openapi = [
    'openapi' => '3.1.0',
    'info' => [
        'title' => 'OGTE (Online Graded Text Editor)',
        'version' => '1.0.0',
        'description' => 'Measure the level of a text against word frequency lists, and simplify or write texts at '
            . 'a level, exposed as a clean REST facade. Authenticate with your Moodle web service token in the '
            . 'X-API-Key header. Each operation is POST /<function> with the function arguments as a JSON body.',
    ],
    'servers' => [
        [
            'url' => $facadebase,
            'description' => 'OGTE REST facade',
        ],
    ],
    'paths' => [],
    'components' => [
        'securitySchemes' => [
            'ApiKeyAuth' => [
                'type' => 'apiKey',
                'in' => 'header',
                'name' => 'X-API-Key',
                'description' => 'A Moodle web service token for the OGTE MCP Service.',
            ],
        ],
        'schemas' => [],
    ],
    'security' => [
        ['ApiKeyAuth' => []],
    ],
];

// The OAuth2 scheme is only advertised when the shared local_oauthmcp authorization server
// plugin is installed - see mod_ogte_mcp_oauth_resources() in lib.php.
if (class_exists('\local_oauthmcp\api')) {
    $openapi['components']['securitySchemes']['OAuth2'] = [
        'type' => 'oauth2',
        'flows' => [
            'authorizationCode' => [
                'authorizationUrl' => $CFG->wwwroot . '/local/oauthmcp/oauth_authorize.php',
                'tokenUrl' => $CFG->wwwroot . '/local/oauthmcp/oauth_token.php',
                'refreshUrl' => $CFG->wwwroot . '/local/oauthmcp/oauth_token.php',
                'scopes' => ['ogte' => 'Use the OGTE tools'],
            ],
        ],
    ];
    $openapi['security'][] = ['OAuth2' => ['ogte']];
}

foreach (facade::functions_info() as $name => $functioninfo) {
    // Clean path: the function name without the component prefix. The dispatcher re-adds it.
    $path = '/' . facade::short_name($name);

    $operation = [
        'summary' => $functioninfo->description,
        'description' => $functioninfo->description,
        'operationId' => $name,
        'responses' => [
            '200' => [
                'description' => 'Successful response.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'data' => $functioninfo->returns_desc !== null
                                    ? facade::build_schema_from_structure($functioninfo->returns_desc)
                                    : ['description' => 'The function result.'],
                            ],
                        ],
                    ],
                ],
            ],
            'default' => [
                'description' => 'Error response.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'error' => ['type' => 'boolean'],
                                'message' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    // Request body: the function's arguments as a JSON object (only when it takes any).
    if (!empty($functioninfo->parameters_desc->keys)) {
        $bodyschema = facade::build_schema_from_structure($functioninfo->parameters_desc);
        $operation['requestBody'] = [
            'required' => !empty($bodyschema['required']),
            'content' => [
                'application/json' => [
                    'schema' => $bodyschema,
                ],
            ],
        ];
    }

    $openapi['paths'][$path] = ['post' => $operation];
}

// Agent guidance. Standard OpenAPI x- extension, ignored by strict validators but read by agents.
$openapi['x-agent-instructions'] = [
    'title' => 'Agent workflow for the OGTE tools',
    'instructions' => facade::agent_instructions(),
    'authentication' => [
        'how' => "Send your Moodle web service token in the 'X-API-Key' request header on every call.",
        'getting_a_token' => "Create a token in Moodle (Site administration > Server > Web services > Manage tokens) "
            . "for the 'OGTE MCP Service'. The user needs the mod/ogte:usemcp capability.",
        'calls' => "Every operation is POST /<function> (the function name without the 'mod_ogte_' prefix), with the "
            . 'arguments as a JSON body. Read responses as {"data": ...} on success or {"error": true, "message": ...} '
            . 'on failure.',
    ],
    'typical_workflow' => [
        ['step' => 1, 'call' => 'POST /list_wordlists', 'purpose' => 'Get the word lists, their ids and their levels.'],
        ['step' => 2, 'call' => 'POST /evaluate_passage', 'purpose' => 'See what level a text is at.',
            'body' => ['listid' => '<listid>', 'passage' => '<text>']],
        ['step' => 3, 'call' => 'POST /simplify_passage', 'purpose' => 'Rewrite the text at an easier level.',
            'body' => ['listid' => '<listid>', 'level' => '<level number>', 'passage' => '<text>']],
        ['step' => 4, 'call' => 'POST /generate_passage', 'purpose' => 'Or write a new text at a level.',
            'body' => ['listid' => '<listid>', 'level' => '<level number>', 'topic' => '<what it is about>']],
    ],
];

// An empty PHP array encodes as a JSON array ([]); components.schemas must be a JSON
// object ({}) or the OpenAI custom GPT schema validator warns. Force an object when empty.
if (empty($openapi['components']['schemas'])) {
    $openapi['components']['schemas'] = new \stdClass();
}

echo json_encode($openapi, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
