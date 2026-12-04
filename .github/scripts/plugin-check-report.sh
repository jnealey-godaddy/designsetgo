#!/usr/bin/env bash
#
# Turns the raw output of `wp plugin check --format=strict-json` into a
# pass/fail verdict and a Markdown report for the PR comment / job summary.
#
# Usage: plugin-check-report.sh <exit-code> <stdout-file> <stderr-file> <report-file>
#
# Exits 0 only when Plugin Check positively ran to completion and reported no
# ERROR-level findings. Anything else (non-zero exit, PHP fatal, out-of-memory,
# missing or unparseable output) is a failure: a check that did not run must
# never be reported as "Passed".
#
# A completed `wp plugin check` run prints exactly one of these to stdout:
#   - "Success: Checks complete. No errors found."   (nothing found at all)
#   - a single-line JSON array of findings            (strict-json format;
#     "[]" when every finding was filtered out by --ignore-codes)

set -uo pipefail

PCP_EXIT="$1"
STDOUT_FILE="$2"
STDERR_FILE="$3"
REPORT_FILE="$4"

MAX_ROWS=200
RUN_URL="${GITHUB_SERVER_URL:-https://github.com}/${GITHUB_REPOSITORY:-}/actions/runs/${GITHUB_RUN_ID:-}"

STATUS="failed"
REASON=""
ERRORS=0
WARNINGS=0
FINDINGS_JSON="[]"

# The JSON results line, if any (WP-CLI prints it as one line).
JSON_LINE="$(grep -E '^\[' "${STDOUT_FILE}" | tail -n 1 || true)"

# Everything that is not the JSON results line, used to look for fatal errors
# without matching on the text of a finding's message.
NON_JSON_OUTPUT="$(grep -vE '^\[' "${STDOUT_FILE}" || true; cat "${STDERR_FILE}" 2>/dev/null || true)"

if [ "${PCP_EXIT}" -ne 0 ]; then
	REASON="\`wp plugin check\` exited with code ${PCP_EXIT}; the check did not run to completion."
elif grep -qiE 'critical error on this website|PHP Fatal error|Allowed memory size of [0-9]+ bytes exhausted' <<< "${NON_JSON_OUTPUT}"; then
	REASON="A PHP fatal error was reported while running Plugin Check."
elif grep -q '^Success: ' "${STDOUT_FILE}"; then
	STATUS="passed"
elif [ -n "${JSON_LINE}" ] && printf '%s' "${JSON_LINE}" | jq -e 'type == "array"' > /dev/null 2>&1; then
	FINDINGS_JSON="${JSON_LINE}"
	ERRORS="$(printf '%s' "${FINDINGS_JSON}" | jq '[.[] | select(.type == "ERROR")] | length')"
	WARNINGS="$(printf '%s' "${FINDINGS_JSON}" | jq '[.[] | select(.type == "WARNING")] | length')"
	if [ "${ERRORS}" -gt 0 ]; then
		REASON="Plugin Check found ${ERRORS} error(s)."
	else
		STATUS="passed"
	fi
else
	REASON="Plugin Check produced no recognisable result (no success message and no JSON results)."
fi

TOTAL="$(printf '%s' "${FINDINGS_JSON}" | jq 'length')"

{
	echo "## Plugin Check Results"
	echo ""
	if [ "${STATUS}" = "passed" ]; then
		echo "**Status: Passed** (${ERRORS} error(s), ${WARNINGS} warning(s))"
	else
		echo "**Status: Failed** — ${REASON}"
	fi
	echo ""

	if [ "${TOTAL}" -gt 0 ]; then
		echo "| Type | Code | File | Line | Message |"
		echo "| --- | --- | --- | --- | --- |"
		printf '%s' "${FINDINGS_JSON}" | jq -r --argjson max "${MAX_ROWS}" '
			sort_by(if .type == "ERROR" then 0 else 1 end, .file, .line)
			| .[:$max][]
			| [ .type, ("`" + .code + "`"), ("`" + (.file // "") + "`"), ((.line // 0) | tostring),
				((.message // "") | gsub("[\r\n]+"; " ") | gsub("\\|"; "\\|")) ]
			| "| " + join(" | ") + " |"'
		if [ "${TOTAL}" -gt "${MAX_ROWS}" ]; then
			echo ""
			echo "_Showing the first ${MAX_ROWS} of ${TOTAL} findings. See the [workflow run](${RUN_URL}) for the full list._"
		fi
		echo ""
	elif [ "${STATUS}" = "passed" ]; then
		echo "No errors or warnings reported."
		echo ""
	fi

	# The run did not produce findings to show (fatal error, crash, unparseable
	# output): include the tail of the raw output so the cause is visible.
	if [ "${STATUS}" != "passed" ] && [ "${TOTAL}" -eq 0 ]; then
		echo "<details>"
		echo "<summary>Command output (last 60 lines)</summary>"
		echo ""
		echo '```'
		{ cat "${STDOUT_FILE}"; cat "${STDERR_FILE}" 2>/dev/null; } | tail -n 60 | cut -c1-500
		echo '```'
		echo ""
		echo "</details>"
		echo ""
	fi

	echo "[Workflow run](${RUN_URL})"
} > "${REPORT_FILE}"

if [ "${STATUS}" = "passed" ]; then
	echo "Plugin Check passed: ${ERRORS} error(s), ${WARNINGS} warning(s)."
	exit 0
fi

echo "::error title=Plugin Check failed::${REASON}"
exit 1
