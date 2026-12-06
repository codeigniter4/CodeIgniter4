<?php

/*
 | --------------------------------------------------------------------
 | App Namespace
 | --------------------------------------------------------------------
 |
 | This defines the default Namespace that is used throughout
 | CodeIgniter to refer to the Application directory. Change
 | this constant to change the namespace that all application
 | classes should use.
 |
 | NOTE: changing this will require manually modifying the
 | existing namespaces of App\* namespaced-classes.
 */
if (! defined('APP_NAMESPACE')) {
    define('APP_NAMESPACE', 'App');
}

/*
 | --------------------------------------------------------------------------
 | Composer Path
 | --------------------------------------------------------------------------
 |
 | The path that Composer's autoload file is expected to live. By default,
 | the vendor folder is in the Root directory, but you can customize that here.
 */
if (! defined('COMPOSER_PATH')) {
    define('COMPOSER_PATH', ROOTPATH . 'vendor/autoload.php');
}

/*
 |--------------------------------------------------------------------------
 | Timing Constants
 |--------------------------------------------------------------------------
 |
 | Provide simple ways to work with the myriad of PHP functions that
 | require information to be in seconds.
 */
if (! defined('SECOND')) {
    define('SECOND', 1);
}
if (! defined('MINUTE')) {
    define('MINUTE', 60);
}
if (! defined('HOUR')) {
    define('HOUR', 3_600);
}
if (! defined('DAY')) {
    define('DAY', 86_400);
}
if (! defined('WEEK')) {
    define('WEEK', 604_800);
}
if (! defined('MONTH')) {
    define('MONTH', 2_592_000);
}
if (! defined('YEAR')) {
    define('YEAR', 31_536_000);
}
if (! defined('DECADE')) {
    define('DECADE', 315_360_000);
}

/*
 | --------------------------------------------------------------------------
 | Exit Status Codes
 | --------------------------------------------------------------------------
 |
 | Used to indicate the conditions under which the script is exit()ing.
 | While there is no universal standard for error codes, there are some
 | broad conventions.  Three such conventions are mentioned below, for
 | those who wish to make use of them.  The CodeIgniter defaults were
 | chosen for the least overlap with these conventions, while still
 | leaving room for others to be defined in future versions and user
 | applications.
 |
 | The three main conventions used for determining exit status codes
 | are as follows:
 |
 |    Standard C/C++ Library (stdlibc):
 |       http://www.gnu.org/software/libc/manual/html_node/Exit-Status.html
 |       (This link also contains other GNU-specific conventions)
 |    BSD sysexits.h:
 |       http://www.gsp.com/cgi-bin/man.cgi?section=3&topic=sysexits
 |    Bash scripting:
 |       http://tldp.org/LDP/abs/html/exitcodes.html
 |
 */
if (! defined('EXIT_SUCCESS')) {
    define('EXIT_SUCCESS', 0); // no errors
}
if (! defined('EXIT_ERROR')) {
    define('EXIT_ERROR', 1); // generic error
}
if (! defined('EXIT_CONFIG')) {
    define('EXIT_CONFIG', 3); // configuration error
}
if (! defined('EXIT_UNKNOWN_FILE')) {
    define('EXIT_UNKNOWN_FILE', 4); // file not found
}
if (! defined('EXIT_UNKNOWN_CLASS')) {
    define('EXIT_UNKNOWN_CLASS', 5); // unknown class
}
if (! defined('EXIT_UNKNOWN_METHOD')) {
    define('EXIT_UNKNOWN_METHOD', 6); // unknown class member
}
if (! defined('EXIT_USER_INPUT')) {
    define('EXIT_USER_INPUT', 7); // invalid user input
}
if (! defined('EXIT_DATABASE')) {
    define('EXIT_DATABASE', 8); // database error
}
if (! defined('EXIT__AUTO_MIN')) {
    define('EXIT__AUTO_MIN', 9); // lowest automatically-assigned error code
}
if (! defined('EXIT__AUTO_MAX')) {
    define('EXIT__AUTO_MAX', 125); // highest automatically-assigned error code
}
