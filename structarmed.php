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

use Boundwize\StructArmed\Architecture;
use Boundwize\StructArmed\Preset\Preset;
use Boundwize\StructArmed\Preset\Presets\CodeQualityPreset;
use Boundwize\StructArmed\Preset\Presets\Psr4Preset;
use Boundwize\StructArmed\Rule\Rules\Class_\ExtendedClassMustBeAbstractOrInstantiatedRule;
use Boundwize\StructArmed\Rule\Rules\Class_\MustBeFinalRule;
use Boundwize\StructArmed\Rule\Rules\Function_\MustHaveReturnTypeFunctionRule;
use CodeIgniter\Cache\ResponseCache;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\DataCaster\DataCaster;
use CodeIgniter\DataConverter\DataConverter;
use CodeIgniter\Entity\Cast\CastInterface;
use CodeIgniter\Entity\Cast\URICast;
use CodeIgniter\Entity\Entity;
use CodeIgniter\Entity\Exceptions\CastException;
use CodeIgniter\Helpers\Array\ArrayHelper;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\FormRequest;
use CodeIgniter\HTTP\Header;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\ResponseTrait;
use CodeIgniter\HTTP\SSEResponse;
use CodeIgniter\HTTP\StreamResponse;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Log\Handlers\ChromeLoggerHandler;
use CodeIgniter\Pager\PagerInterface;
use CodeIgniter\Security\CheckPhpIni;
use CodeIgniter\Validation\Validation;
use CodeIgniter\View\Plugins;
use CodeIgniter\View\RendererInterface;
use CodeIgniter\View\Table;

return Architecture::define()
    ->skip([
        Psr4Preset::CLASSES_MUST_MATCH_COMPOSER => [
            __DIR__ . '/tests/system/Config/fixtures',
        ],
        __DIR__ . '/system/ThirdParty',
        CodeQualityPreset::ANONYMOUS_FUNCTIONS_MUST_BE_STATIC => [
            __DIR__ . '/system/View/Cells/Cell.php',
        ],
    ])
    ->baseline(__DIR__ . '/structarmed-baseline.php')
    ->cacheDirectory(is_dir('/tmp') ? '/tmp/structarmed' : null)
    ->withPresets(Preset::PSR4(), Preset::CODEQUALITY())

    ->layer('Helpers', __DIR__ . '/system/Helpers')
    ->rule('helpers.functions_must_have_return_type', new MustHaveReturnTypeFunctionRule('Helpers'))

    ->rule('base_classes.must_be_abstract', new ExtendedClassMustBeAbstractOrInstantiatedRule('Source', '/^CodeIgniter\\\\.*Base.*$/'))
    ->rule('lock_stores.must_be_final', new MustBeFinalRule('Source', '/^CodeIgniter\\\\Cache\\\\LockStores\\\\.*$/'))

    // Resolve CodeIgniter layers from class names because several layers share directories.
    ->layerPattern('API', '/^CodeIgniter\\\\API\\\\.*$/')
    ->layerPattern('Cache', '/^CodeIgniter\\\\Cache\\\\.*$/')
    ->layerPattern('Controller', '/^CodeIgniter\\\\Controller$/')
    ->layerPattern('Cookie', '/^CodeIgniter\\\\Cookie\\\\.*$/')
    ->layerPattern('Database', '/^CodeIgniter\\\\Database\\\\.*$/')
    ->layerPattern('DataCaster', '/^CodeIgniter\\\\DataCaster\\\\.*$/')
    ->layerPattern('DataConverter', '/^CodeIgniter\\\\DataConverter\\\\.*$/')
    ->layerPattern('Email', '/^CodeIgniter\\\\Email\\\\.*$/')
    ->layerPattern('Encryption', '/^CodeIgniter\\\\Encryption\\\\.*$/')
    ->layerPattern('Entity', '/^CodeIgniter\\\\Entity\\\\.*$/')
    ->layerPattern('Events', '/^CodeIgniter\\\\Events\\\\.*$/')
    ->layerPattern('Files', '/^CodeIgniter\\\\Files\\\\.*$/')
    ->layerPattern('Filters', '/^CodeIgniter\\\\Filters\\\\Filter.*$/')
    ->layerPattern('Format', '/^CodeIgniter\\\\Format\\\\.*$/')
    ->layerPattern('Honeypot', '/^CodeIgniter\\\\.*Honeypot.*$/')
    ->layerPattern('Input', '/^CodeIgniter\\\\Input\\\\.*$/')
    ->layerPattern('URI', '/^CodeIgniter\\\\HTTP\\\\URI$/')
    ->layerPattern('HTTP', '/^CodeIgniter\\\\HTTP\\\\.*$/', '/(Exception|URI)/')
    ->layerPattern('I18n', '/^CodeIgniter\\\\I18n\\\\.*$/')
    ->layerPattern('Images', '/^CodeIgniter\\\\Images\\\\.*$/')
    ->layerPattern('Language', '/^CodeIgniter\\\\Language\\\\.*$/')
    ->layerPattern('Lock', '/^CodeIgniter\\\\Lock\\\\.*$/')
    ->layerPattern('Log', '/^CodeIgniter\\\\Log\\\\.*$/')
    ->layerPattern('Model', '/^CodeIgniter\\\\.*Model$/')
    ->layerPattern('Modules', '/^CodeIgniter\\\\Modules\\\\.*$/')
    ->layerPattern('Pager', '/^CodeIgniter\\\\Pager\\\\.*$/')
    ->layerPattern('Publisher', '/^CodeIgniter\\\\Publisher\\\\.*$/')
    ->layerPattern('RESTful', '/^CodeIgniter\\\\RESTful\\\\.*$/')
    ->layerPattern('Router', '/^CodeIgniter\\\\Router\\\\.*$/')
    ->layerPattern('Security', '/^CodeIgniter\\\\Security\\\\.*$/')
    ->layerPattern('Session', '/^CodeIgniter\\\\Session\\\\.*$/')
    ->layerPattern('Throttle', '/^CodeIgniter\\\\Throttle\\\\.*$/')
    ->layerPattern('Typography', '/^CodeIgniter\\\\Typography\\\\.*$/')
    ->layerPattern('Validation', '/^CodeIgniter\\\\Validation\\\\.*$/', '/^CodeIgniter\\\\Validation\\\\FormatRules$/')
    ->layerPattern('View', '/^CodeIgniter\\\\View\\\\.*$/')
    ->ruleset([
        'API'           => ['Format', 'HTTP', 'Database', 'Model', 'Pager', 'URI'],
        'Cache'         => ['I18n'],
        'Controller'    => ['HTTP', 'Validation'],
        'Cookie'        => ['I18n'],
        'Database'      => ['Entity', 'Events', 'I18n'],
        'DataCaster'    => ['I18n', 'URI', 'Database', 'Encryption'],
        'DataConverter' => ['DataCaster'],
        'Email'         => ['I18n', 'Events'],
        'Entity'        => ['DataCaster', 'I18n'],
        'Files'         => ['I18n'],
        'Filters'       => ['HTTP'],
        'Honeypot'      => ['Filters', 'HTTP'],
        'HTTP'          => ['Cookie', 'Files', 'I18n', 'Input', 'Security', 'URI'],
        'Input'         => ['I18n'],
        'Images'        => ['Files', 'I18n'],
        'Lock'          => ['Cache'],
        'Model'         => ['Database', 'DataCaster', 'DataConverter', 'Entity', 'I18n', 'Pager', 'Validation'],
        'Pager'         => ['URI', 'View'],
        'Publisher'     => ['Files', 'URI'],
        // +API = API + its allowed layers; +Controller = Controller + its allowed layers
        'RESTful'    => ['+API', '+Controller'],
        'Router'     => ['HTTP', 'I18n'],
        'Security'   => ['Cookie', 'HTTP', 'I18n', 'Session'],
        'Session'    => ['Cookie', 'Database', 'HTTP', 'I18n'],
        'Throttle'   => ['Cache', 'I18n'],
        'Validation' => ['Database', 'HTTP', 'Helpers', 'I18n', 'Input'],
        'View'       => ['Cache'],
    ])
    ->forbidCircularDependencies(except: [
        'DataCaster' => ['Database'],
        'Files'      => ['Helpers'],
        'HTTP'       => ['Helpers', 'Security'],
        'Helpers'    => ['Router', 'Validation'],
    ])
    ->skipPathsForRuleset(['*test*'])
    // Skip violations for class-specific dependencies.
    ->skipClassViolation(ResponseCache::class, [
        CLIRequest::class,
        Header::class,
        IncomingRequest::class,
        ResponseInterface::class,
    ])
    ->skipClassViolation(DataCaster::class, [
        CastInterface::class,
        CastException::class,
    ])
    ->skipClassViolation(CodeIgniter\DataCaster\Exceptions\CastException::class, [
        CastException::class,
    ])
    ->skipClassViolation(DataConverter::class, [
        Entity::class,
    ])
    ->skipClassViolation(URICast::class, [
        URI::class,
    ])
    ->skipClassViolation(FormRequest::class, [
        ArrayHelper::class,
    ])
    ->skipClassViolation(ChromeLoggerHandler::class, [
        ResponseInterface::class,
    ])
    ->skipClassViolation(CheckPhpIni::class, [
        Table::class,
    ])
    ->skipClassViolation(Table::class, [
        BaseResult::class,
    ])
    ->skipClassViolation(Plugins::class, [
        URI::class,
    ])

    // BC changes that should be fixed
    ->skipClassViolation(ResponseTrait::class, [PagerInterface::class])
    ->skipClassViolation(ResponseInterface::class, [PagerInterface::class])
    ->skipClassViolation(Response::class, [PagerInterface::class])
    ->skipClassViolation(RedirectResponse::class, [PagerInterface::class])
    ->skipClassViolation(DownloadResponse::class, [PagerInterface::class])
    ->skipClassViolation(SSEResponse::class, [PagerInterface::class])
    ->skipClassViolation(StreamResponse::class, [PagerInterface::class])
    ->skipClassViolation(Validation::class, [RendererInterface::class]);
