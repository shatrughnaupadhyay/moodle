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

namespace theme_boost;

use core\output\theme_config;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Check the compiled Boost overrides for Swagger UI's light palette.
 *
 * @package    theme_boost
 * @copyright  2026 Shatrughna Upadhyay
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class swagger_contrast_test extends \advanced_testcase {
    /**
     * Check Boost's compiled styles without fetching Swagger UI from the CDN.
     */
    public function test_dark_mode_styles(): void {
        $this->resetAfterTest();
        $css = theme_config::load('boost')->get_css_content_debug('scss', null, null);

        // Collect the declarations per selector because the compiler can group several selectors in one rule.
        $styles = [];
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $declarations]) {
            foreach (explode(',', $selectors) as $selector) {
                if (preg_match('/^\[data-bs-theme=["\']?dark["\']?\]\s+#swagger-ui\s+(.+)$/', trim($selector), $matches)) {
                    $styles[$matches[1]] = ($styles[$matches[1]] ?? '') . $declarations;
                }
            }
        }

        $textselectors = [
            '.info .title',
            '.info p',
            '.col_header',
            '.response-col_status',
            '.responses-inner',
            '.responses-inner .tab li',
            '.authorization__btn',
        ];
        foreach ($textselectors as $selector) {
            $this->assertArrayHasKey($selector, $styles);
            $this->assertMatchesRegularExpression('/color:\s*var\(--mds-text-default\)/', $styles[$selector]);
        }
        $this->assertMatchesRegularExpression('/fill:\s*currentColor/i', $styles['.authorization__btn svg'] ?? '');
        $this->assertMatchesRegularExpression('/opacity:\s*1\b/', $styles['.authorization__btn .unlocked'] ?? '');
    }
}
