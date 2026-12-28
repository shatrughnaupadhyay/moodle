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

namespace core\router\schema;

use core\param;
use core\router\parameters\path_user;
use core\router\schema\objects\array_of_strings;
use core\tests\router\route_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests for shared OpenAPI component references.
 *
 * @package    core
 * @copyright  2026 Shatrughna Upadhyay
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(openapi_base::class)]
final class openapi_base_test extends route_testcase {
    /**
     * Validation settings alone must not create a second component.
     *
     * @param bool $customfirst Whether to register the customised instance first.
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_identical_descriptions_share_a_component(bool $customfirst): void {
        $spec = new specification();
        $default = new array_of_strings();
        $custom = new array_of_strings(valueparamtype: param::INT);
        $reference = $custom->get_reference();

        foreach ($customfirst ? [$custom, $default] : [$default, $custom] as $schema) {
            $this->assertSame($reference, $schema->get_openapi_schema($spec)->{'$ref'});
        }

        $this->assertSame(openapi_base::get_reference_for_class(array_of_strings::class), $reference);
        $schemas = $spec->get_schema()->components->schemas;
        $this->assertCount(1, (array) $schemas);
        $this->assertEquals($default->get_openapi_description($spec), $schemas->{$default->get_reference(false)});
    }

    /**
     * A nested reference must resolve in each specification, even when requested before registration.
     */
    public function test_nested_references_use_the_published_description(): void {
        $child = new array_of_strings(valueparamtype: param::INT);
        $parent = new path_user(schema: $child);
        $reference = $parent->get_reference();
        $equivalent = new path_user(schema: new array_of_strings());
        $different = new path_user();

        foreach ([[$parent, $different], [$different, $equivalent]] as $parameters) {
            $spec = new specification();
            foreach ($parameters as $parameter) {
                $parameter->get_openapi_schema($spec);
            }

            $components = $spec->get_schema()->components;
            $this->assertTrue($spec->is_reference_defined($reference));
            $this->assertCount(2, (array) $components->parameters);
            $nested = $components->parameters->{$parent->get_reference(false)}->schema;
            $this->assertSame($child->get_reference(), $nested->{'$ref'});
            $this->assertTrue($spec->is_reference_defined($nested->{'$ref'}));
            $this->assertSame('string', $components->parameters->{$different->get_reference(false)}->schema->type);
        }
    }

    /**
     * Component names remain specific to their class even if the descriptions match.
     */
    public function test_identical_descriptions_from_different_classes(): void {
        $spec = new specification();
        $user = new path_user();
        $other = $this->getMockBuilder(path_user::class)->onlyMethods([])->getMock();

        $this->assertEquals($user->get_openapi_description($spec), $other->get_openapi_description($spec));
        $this->assertNotSame($user->get_openapi_schema($spec)->{'$ref'}, $other->get_openapi_schema($spec)->{'$ref'});
        $this->assertCount(2, (array) $spec->get_schema()->components->parameters);
    }
}
