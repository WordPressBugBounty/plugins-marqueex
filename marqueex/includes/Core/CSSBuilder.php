<?php

namespace Wpxero\Marqueex\Core;

use Wpxero\Marqueex\Core\Property;
use Wpxero\Marqueex\Core\Settings;

defined('ABSPATH') || exit;

const PROPERTIES = array(
    'accentColor',
    'alignItems',
    'backgroundColor',
    'backgroundImage',
    'backgroundSize',
    'borderBottom',
    'borderBottomLeftRadius',
    'borderBottomRightRadius',
    'borderLeft',
    'borderRight',
    'borderTop',
    'borderTopLeftRadius',
    'borderTopRightRadius',
    'bottom',
    'boxShadow',
    'color',
    'display',
    'flexBasis',
    'flexDirection',
    'flexGrow',
    'flexShrink',
    'flexWrap',
    'fontSize',
    'fontStyle',
    'fontWeight',
    'gap',
    'height',
    'justifyContent',
    'lineHeight',
    'listStyleType',
    'left',
    'margin',
    'marginBottom',
    'marginLeft',
    'marginRight',
    'marginTop',
    'maxHeight',
    'maxWidth',
    'minHeight',
    'minWidth',
    'padding',
    'paddingBottom',
    'paddingLeft',
    'paddingRight',
    'paddingTop',
    'position',
    'overflowX',
    'overflowY',
    'right',
    'textAlign',
    'textTransform',
    'top',
    'verticalAlign',
    'whiteSpace',
    'width',
);

/**
 * Creates minimized CSS rulesets.
 *
 * Instantiate a fresh builder per CSS build — this object accumulates
 * declarations in $state, so it must NOT be shared (it was previously a
 * Singleton, which leaked declarations across attributes and blocks).
 */
class CSSBuilder {

    /**
     * List of declarations indexed by media type.
     *
     * @var array
     */
    protected array $state = array(
        'desktop' => array(),
        'desktopHover' => array(),
        'tablet' => array(),
        'tabletHover' => array(),
        'mobile' => array(),
        'mobileHover' => array(),
    );

    /**
     * Add all attributes/properties.
     *
     * @param array $attributes
     * @return void
     */
    public function add_attributes(array $attributes) {
        foreach ($attributes as $name => $value) {
            if (!is_int($name)) {
                $this->add_property($name, $value);
            }
        }
    }

    /**
     * Add a new property to the right state.
     *
     * @param string              $name
     * @param string|integer|null $value
     * @return void
     */
    protected function add_property(string $name, $value): void {
        // Fresh Property each call so device/hover never leak from a previous
        // property (Property::parse() does not reset those fields).
        $property = new Property();
        $property->set_property($name);
        if (in_array($property->name, PROPERTIES, true) && self::is_safe_value($value)) {
            $state = &$this->state[$this->state_name($property)];
            $state[$property->name] = $value;
        }
    }

    /**
     * Whether a block attribute value may be printed as a CSS declaration value.
     *
     * Block attributes are author-controlled (Contributor+) and land in an
     * inline <style>. Braces would close the block's own ruleset and style the
     * whole page; angle brackets and backslashes (CSS escapes can spell a brace)
     * have no use in the supported properties. Arrays are not CSS values.
     *
     * @param mixed $value
     * @return bool
     */
    private static function is_safe_value($value): bool {
        if (is_int($value) || is_float($value)) {
            return true;
        }
        return is_string($value) && '' !== $value && !preg_match('/[{}<>\\\\]/', $value);
    }

    /**
     * Gets the state key.
     *
     * @param Property $property
     * @return string
     */
    private function state_name(Property $property): string {
        switch ($property->device) {
            case 'mobile':
                return $property->hover ? 'mobileHover' : 'mobile';
            case 'tablet':
                return $property->hover ? 'tabletHover' : 'tablet';
        }
        return $property->hover ? 'desktopHover' : 'desktop';
    }

    /**
     * Generate the CSS using the given selector.
     *
     * @param string $id
     * @param array  $options
     * @return string
     */
    public function to_css(string $id, array $options = array()): string {
        $selector = $options['selector'] ?? null;

        // Honor the user-configured responsive breakpoints. Defaults match the
        // previously hardcoded 1024px / 480px, so default output is unchanged.
        $breakpoints = Settings::get('compatibility.responsive_breakpoints', array());
        $tablet_bp = intval($breakpoints['tablet'] ?? 1024);
        $mobile_bp = intval($breakpoints['mobile'] ?? 480);

        $rulesets = array();

        if (!empty($this->state['desktop'])) {
            $ruleset = $this->ruleset($id, $this->state['desktop'], $selector);
            if ($ruleset) {
                $rulesets[] = $ruleset;
            }
            if ($this->state['desktop']['customCSS'] ?? '') {
                $rulesets[] = $this->state['desktop']['customCSS'];
            }
        }
        if (!empty($this->state['desktopHover'])) {
            $rulesets[] = $this->ruleset($id, $this->state['desktopHover'], $selector, true);
        }

        if (!empty($this->state['tablet'])) {
            $ruleset = $this->ruleset($id, $this->state['tablet'], $selector);
            if ($ruleset) {
                $rulesets[] = '@media (max-width:' . $tablet_bp . 'px){' . $ruleset . '}';
            }
            if ($this->state['tablet']['customCSS'] ?? '') {
                $rulesets[] = '@media (max-width:' . $tablet_bp . 'px){' . $this->state['tablet']['customCSS'] . '}';
            }
        }
        if (!empty($this->state['tabletHover'])) {
            $rulesets[] = '@media (max-width:' . $tablet_bp . 'px){' . $this->ruleset($id, $this->state['tabletHover'], $selector, true) . '}';
        }

        if (!empty($this->state['mobile'])) {
            $ruleset = $this->ruleset($id, $this->state['mobile'], $selector);
            if ($ruleset) {
                $rulesets[] = '@media (max-width:' . $mobile_bp . 'px){' . $ruleset . '}';
            }
            if ($this->state['mobile']['customCSS'] ?? '') {
                $rulesets[] = '@media (max-width:' . $mobile_bp . 'px){' . $this->state['mobile']['customCSS'] . '}';
            }
        }
        if (!empty($this->state['mobileHover'])) {
            $rulesets[] = '@media (max-width:' . $mobile_bp . 'px){' . $this->ruleset($id, $this->state['mobileHover'], $selector, true) . '}';
        }

        return join("\n", $rulesets);
    }

    /**
     * Creates a ruleset for the selector from the given style.
     *
     * @param string      $id
     * @param array       $style
     * @param string|null $selector
     * @param bool        $hover
     * @return string
     */
    private function ruleset(string $id, array $style, ?string $selector = null, bool $hover = false): string {
        $array = array();

        foreach ($style as $name => $value) {
            if ('customCSS' !== $name) {
                $property = self::kebab_case($name);
                // if (is_array($value)) {
                //     error_log(print_r($value, true)); // Log the array for debugging
                // }
                $array[] = is_array($value) ? "$property:" . json_encode($value) : "$property:$value";
            }
        }


        $prefix = "#$id";
        if ($selector) {
            $prefix .= " $selector";
        }
        if ($hover) {
            $prefix .= ':hover';
        }

        return (!empty($array)) ? "$prefix{" . join(';', $array) . '}' : '';
    }

    /**
     * Converts the JS or underscore name to a CSS property name.
     *
     * @param string $name
     *
     * @return string
     */
    private static function kebab_case(string $name): string {
        $property = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
        return str_replace('_', '-', $property);
    }
}
