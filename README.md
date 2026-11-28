# Moodle OGTE module
- License: http://www.gnu.org/licenses/gpl-2.0.txt
- Learning reflection plugin for students after completion of course
- Teacher could post question for the students to complete
- Question could be standalone or linked to other ogte in the course
- Mode: Download is for students to download their own reflection in PDF

## Install from a compressed file
- Extract the compressed file data
- Rename the main folder to journal
- Copy to the Moodle mod/ folder
- Click the 'Notifications' link on the frontpage administration block or **php admin/cli/upgrade.php** if you have access to a command line interpreter.

# poodll-mod-ogte

## Using OGTE from an AI client (MCP)

AI clients such as Claude, ChatGPT and Gemini can use the OGTE tools through the Model Context
Protocol. The endpoint is `https://your.moodle.site/mod/ogte/mcp.php`.

| Tool | What it does |
| --- | --- |
| `list_wordlists` | The word lists and their levels. Every other tool needs a list id and a level number from here. |
| `list_courses` | The user's courses that have an OGTE activity. Only needed for a course's own word lists. |
| `evaluate_passage` | Coverage of a passage at every level of a list, the level it is at, and the words above a level. No AI. |
| `simplify_passage` | Rewrites a passage to a level of a list, then checks and repairs it. |
| `generate_passage` | Writes a new passage about a topic at a level of a list, then checks and repairs it. |

The site word lists are used by default. A word list that belongs to a course can be used by
passing that course's id as `courseid`, by a user who is enrolled in the course.

### Who can use it

The user needs the `mod/ogte:usemcp` capability in the system context. Managers have it by
default; for anyone else, add it to a role that is assigned at site level. `simplify_passage`
and `generate_passage` call the AI provider chosen in the OGTE settings, at the site's cost.

### Signing in

- **OAuth**: install the [local_oauthmcp](https://github.com/justinhunt/moodle-local_oauthmcp)
  plugin. The client is then given the endpoint URL only, and the user signs in to Moodle and
  approves access. See that plugin's README for the web server settings some clients need.
- **Token**: create a web service token for the "OGTE MCP Service" (Site administration >
  Server > Web services > Manage tokens) and send it in an `X-API-Key` header.

### REST

The same tools are available to REST clients at `mod/ogte/rest.php/<tool>` (POST, with the
arguments as a JSON body). `mod/ogte/openapi.php` gives the OpenAPI specification.

```bash
curl -sS https://your.moodle.site/mod/ogte/rest.php/evaluate_passage \
  -H "X-API-Key: $TOKEN" -H 'Content-Type: application/json' \
  -d '{"listid": 1, "level": 3, "passage": "The cat sat on the mat."}'
```
