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

namespace core\check\environment;

use core\check\result;
use core\di;
use core\http_client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the router environment check.
 *
 * @package    core
 * @category   check
 * @copyright  2026 Shatrughna Upadhyay
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(router::class)]
final class router_test extends \advanced_testcase {
    /**
     * A disabled router needs no HTTP requests.
     */
    public function test_disabled_router(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->routerconfigured = false;
        $client = $this->createMock(http_client::class);
        $client->expects($this->never())->method('get');
        di::set(http_client::class, $client);

        $check = new router();
        $results = $check->get_results();
        $this->assertCount(1, $results);
        $this->assertSame(get_string('routernotconfigured', 'admin'), $results[0]->get_summary());
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
    }

    /**
     * Check the options at the client boundary, before the check's own handler stack takes over.
     */
    public function test_request_options(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->routerconfigured = true;
        $client = $this->createMock(http_client::class);
        $client->expects($this->exactly(5))->method('get')->willReturnCallback(
            function (string $url, array $options): Response {
                $this->assertSame(5, $options['connect_timeout'] ?? null);
                $this->assertSame(10, $options['timeout'] ?? null);
                $this->assertFalse($options['allow_redirects']);
                $this->assertFalse($options['http_errors']);
                $this->assertInstanceOf(HandlerStack::class, $options['handler']);
                return new Response(200);
            },
        );
        di::set(http_client::class, $client);
        (new router())->get_results();
    }

    /**
     * Provide healthy, unreachable and incorrectly configured routes.
     *
     * @return array[] HTTP outcomes, expected probe results and aggregate status.
     */
    public static function probe_provider(): array {
        $ok = result::OK;
        $error = result::ERROR;
        return [
            'healthy routes' => [[200, 200, 404, 302, 302], [$ok, $ok, $ok, $ok, $ok], $ok],
            'connection refused' => [['Connection refused'], [$error], $error],
            'response timeout' => [['Operation timed out'], [$error], $error],
            'timeout after success' => [[200, 'Operation timed out'], [$ok, $error], $error],
            'unexpected HTTP status' => [[503, 200, 404, 302, 302], [$error, $ok, $ok, $ok, $ok], $error],
            'exception with a response' => [['HTTP error', 200, 404, 302, 302], [$error, $ok, $ok, $ok, $ok], $error],
        ];
    }

    /**
     * A missing response ends the check. An unexpected HTTP response still allows further diagnostics.
     *
     * @param array $outcomes HTTP codes or transport error messages.
     * @param array $expected Expected status of each probe.
     * @param string $aggregate Expected status of the whole check.
     */
    #[DataProvider('probe_provider')]
    public function test_probe_results(array $outcomes, array $expected, string $aggregate): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->routerconfigured = true;

        // Both public methods perform a fresh set of probes.
        $queue = [...$outcomes, ...$outcomes];
        $client = $this->createMock(http_client::class);
        $client->expects($this->exactly(count($queue)))->method('get')->willReturnCallback(
            function (string $url) use (&$queue): Response {
                $outcome = array_shift($queue);
                if (is_int($outcome)) {
                    return new Response($outcome);
                }
                $request = new Request('GET', $url);
                throw match ($outcome) {
                    'Connection refused' => new ConnectException($outcome, $request),
                    'HTTP error' => new RequestException($outcome, $request, new Response(503)),
                    default => new RequestException($outcome, $request),
                };
            },
        );
        di::set(http_client::class, $client);

        $check = new router();
        $results = $check->get_results();
        $this->assertSame(
            [result::OK, ...$expected],
            array_map(fn (result $result) => $result->get_status(), $results),
        );
        $last = end($outcomes);
        if (is_string($last)) {
            $details = end($results)->get_details();
            $path = count($outcomes) === 1 ? '/core/check/controller/test' : '/api/rest/v2/openapi.json';
            $this->assertStringContainsString($CFG->wwwroot . $path, $details);
            $this->assertStringContainsString($last, $details);
        } else if ($outcomes[0] === 503) {
            $this->assertStringContainsString('503', $results[1]->get_details());
        }
        $this->assertSame($aggregate, $check->get_result()->get_status());
    }
}
