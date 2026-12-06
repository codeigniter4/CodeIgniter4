<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace CodeIgniter\Config;

use CodeIgniter\View\Filters;
use CodeIgniter\View\Plugins;
use CodeIgniter\View\ViewDecoratorInterface;

/**
 * View configuration.
 */
class View extends BaseConfig
{
    /**
     * When false, the view method will clear the data between each call.
     *
     * @var bool
     */
    public $saveData = true;

    /**
     * Parser Filters map a filter name with any PHP callable. When the
     * Parser prepares a variable for display, it will chain it
     * through the filters in the order defined, inserting any parameters.
     *
     * To prevent potential abuse, all filters MUST be defined here
     * in order for them to be available for use within the Parser.
     *
     * @psalm-suppress UndefinedDocblockClass
     *
     * @var array<string, callable(mixed): mixed>
     */
    public $filters = [];

    /**
     * Parser Plugins provide a way to extend the functionality provided
     * by the core Parser by creating aliases that will be replaced with
     * any callable. Can be single or tag pair.
     *
     * @psalm-suppress UndefinedDocblockClass
     *
     * @var array<string, (callable(mixed...): mixed)|((callable(mixed...): mixed)&string)|list<(callable(mixed...): mixed)&string>>
     */
    public $plugins = [];

    /**
     * When true, Parser conditionals may only contain variables, literals,
     * arithmetic, comparison and logical operators, and parentheses. Enable
     * this when less-trusted users can edit Parser templates. Can be overridden per
     * call with the `restrictConditionals` render option.
     */
    public bool $restrictParserConditionals = false;

    /**
     * Built-in View filters.
     *
     * @var array<string, (callable(mixed): mixed)&string>
     */
    protected $coreFilters = [
        'abs'            => '\abs',
        'capitalize'     => Filters::class . '::capitalize',
        'date'           => Filters::class . '::date',
        'date_modify'    => Filters::class . '::date_modify',
        'default'        => Filters::class . '::default',
        'esc'            => Filters::class . '::esc',
        'excerpt'        => Filters::class . '::excerpt',
        'highlight'      => Filters::class . '::highlight',
        'highlight_code' => Filters::class . '::highlight_code',
        'limit_words'    => Filters::class . '::limit_words',
        'limit_chars'    => Filters::class . '::limit_chars',
        'local_currency' => Filters::class . '::local_currency',
        'local_number'   => Filters::class . '::local_number',
        'lower'          => '\strtolower',
        'nl2br'          => Filters::class . '::nl2br',
        'number_format'  => '\number_format',
        'prose'          => Filters::class . '::prose',
        'round'          => Filters::class . '::round',
        'strip_tags'     => '\strip_tags',
        'title'          => Filters::class . '::title',
        'upper'          => '\strtoupper',
    ];

    /**
     * Built-in View plugins.
     *
     * @var array<string, (callable(mixed...): mixed)|((callable(mixed...): mixed)&string)|list<(callable(mixed...): mixed)&string>>
     */
    protected $corePlugins = [
        'csp_script_nonce'  => Plugins::class . '::cspScriptNonce',
        'csp_style_nonce'   => Plugins::class . '::cspStyleNonce',
        'current_url'       => Plugins::class . '::currentURL',
        'previous_url'      => Plugins::class . '::previousURL',
        'mailto'            => Plugins::class . '::mailto',
        'safe_mailto'       => Plugins::class . '::safeMailto',
        'lang'              => Plugins::class . '::lang',
        'validation_errors' => Plugins::class . '::validationErrors',
        'route'             => Plugins::class . '::route',
        'siteURL'           => Plugins::class . '::siteURL',
    ];

    /**
     * View Decorators are class methods that will be run in sequence to
     * have a chance to alter the generated output just prior to caching
     * the results.
     *
     * All classes must implement CodeIgniter\View\ViewDecoratorInterface
     *
     * @var list<class-string<ViewDecoratorInterface>>
     */
    public array $decorators = [];

    /**
     * Merge the built-in and developer-configured filters and plugins,
     * with preference to the developer ones.
     */
    public function __construct()
    {
        $this->filters = array_merge($this->coreFilters, $this->filters);
        $this->plugins = array_merge($this->corePlugins, $this->plugins);

        parent::__construct();
    }
}
