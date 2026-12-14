# Validation

CodeIgniter provides a comprehensive data validation class that helps minimize the amount of code you'll write.

## Overview

Before explaining CodeIgniter's approach to data validation, let's describe the ideal scenario:

1.  A form is displayed.
2.  You fill it in and submit it.
3.  If you submitted something invalid, or perhaps missed a required item, the form is redisplayed containing your data along with an error message describing the problem.
4.  This process continues until you have submitted a valid form.

On the receiving end, the script must:

1.  Check for required data.
2.  Verify that the data is of the correct type, and meets the correct criteria. For example, if a username is submitted it must be validated to contain only permitted characters. It must be of a minimum length, and not exceed a maximum length. The username can't be someone else's existing username, or perhaps even a reserved word. Etc.
3.  Sanitize the data for security.
4.  Pre-format the data if needed.
5.  Prep the data for insertion in the database.

Although there is nothing terribly complex about the above process, it usually requires a significant amount of code, and to display error messages, various control structures are usually placed within the form HTML. Form validation, while simple to create, is generally very messy and tedious to implement.

## Form Validation Tutorial

What follows is a "hands-on" tutorial for implementing CodeIgniter's Form Validation.

In order to implement form validation, you'll need three things:

1.  A [View](../outgoing/views.md) file containing a form.
2.  A View file containing a "success" message to be displayed upon successful submission.
3.  A [controller](../incoming/controllers.md) method to receive and process the submitted data.

Let's create those three things, using a member sign-up form as the example.

### The Form

Using a text editor, create a form called **signup.php**. In it, place this code and save it to your **app/Views/** folder:

```
<html>
<head>
    <title>My Form</title>
</head>
<body>

    <?= validation_list_errors() ?>

    <?= form_open('form') ?>

        <h5>Username</h5>
        <input type="text" name="username" value="<?= set_value('username') ?>" size="50">

        <h5>Password</h5>
        <input type="text" name="password" value="<?= set_value('password') ?>" size="50">

        <h5>Password Confirm</h5>
        <input type="text" name="passconf" value="<?= set_value('passconf') ?>" size="50">

        <h5>Email Address</h5>
        <input type="text" name="email" value="<?= set_value('email') ?>" size="50">

        <div><input type="submit" value="Submit"></div>

    <?= form_close() ?>

</body>
</html>
```

### The Success Page

Using a text editor, create a form called **success.php**. In it, place this code and save it to your **app/Views/** folder:

```
<html>
<head>
    <title>My Form</title>
</head>
<body>

    <h3>Your form was successfully submitted!</h3>

    <p><?= anchor('form', 'Try it again!') ?></p>

</body>
</html>
```

### The Controller

Using a text editor, create a controller called **Form.php**. In it, place this code and save it to your **app/Controllers/** folder:

```php
<?php

namespace App\Controllers;

class Form extends BaseController
{
    protected $helpers = ['form'];

    public function index(): string
    {
        if (! $this->request->is('post')) {
            return view('signup');
        }

        $rules = [
            // @TODO
        ];

        $data = $this->request->getPost(array_keys($rules));

        if (! $this->validateData($data, $rules)) {
            return view('signup');
        }

        // If you want to get the validated data.
        $validData = $this->validator->getValidated();

        return view('success');
    }
}
```

!!! note "Note"
    The [$this->request->is()](../incoming/incomingrequest.md#is) method can be used since v4.3.0. In previous versions, you need to use `if (strtolower($this->request->getMethod()) !== 'post')`.

!!! note "Note"
    The [$this->validator->getValidated()](#getting-validated-data) method can be used since v4.4.0.

### The Routes

Then add routes for the controller in **app/Config/Routes.php**:

```php
// ...

$routes->get('form', 'Form::index');
$routes->post('form', 'Form::index');

// ...
```

### Try it!

To try your form, visit your site using a URL similar to this one:

```
example.com/index.php/form/
```

If you submit the form, you should simply see the form reload. That's because you haven't set up any validation rules in [$this->validateData()](../incoming/controllers.md#this-validatedata) yet.

The `validateData()` method is a method in the Controller. It uses the **Validation class** inside. See [$this->validateData()](../incoming/controllers.md#this-validatedata).

!!! note "Note"
    Since you haven't told the `validateData()` method to validate anything yet, it **returns false** (boolean false) **by default**. The `validateData()` method only returns true if it has successfully applied your rules without any of them failing.

### Explanation

You'll notice several things about the above pages.

#### signup.php

The form (**signup.php**) is a standard web form with a couple of exceptions:

1.  It uses a [form helper](../helpers/form_helper.md) to create the form opening and closing. Technically, this isn't necessary. You could create the form using standard HTML. However, the benefit of using the helper is that it generates the action URL for you, based on the URL in your config file. This makes your application more portable in the event your URLs change.

2.  At the top of the form, you'll notice the following function call:

    ```
     <?= validation_list_errors() ?>

    This function will return any error messages sent back by the validator. If there are no messages, it returns an
    empty string.
    ```

#### Form.php

The controller (**Form.php**) has one property: `$helpers`. It loads the form helper used by your view files.

The controller has one method: `index()`. This method returns the **signup** view to show the form when a non-POST request comes. Otherwise, it uses the Controller-provided [$this->validateData()](../incoming/controllers.md#this-validatedata) method. It also runs the validation routine. Based on whether the validation was successful, it either presents the form or the success page.

### Add Validation Rules

Then add validation rules in the controller (**Form.php**):

```php
// ...

$rules = [
    'username' => 'required|max_length[30]',
    'password' => 'required|max_length[255]|min_length[10]',
    'passconf' => 'required|max_length[255]|matches[password]',
    'email'    => 'required|max_length[254]|valid_email',
];

// ...
```

If you submit the form, you should see the success page or the form with error messages.

## Config for Validation

### Traditional and Strict Rules

CodeIgniter 4 has two kinds of Validation rule classes.

The default rule classes (**Strict Rules**) have the namespace `CodeIgniter\Validation\StrictRules`, and they provide strict validation.

The traditional rule classes (**Traditional Rules**) have the namespace `CodeIgniter\Validation`. They are provided for backward compatibility only. They may not validate non-string values correctly and need not be used in new projects.

!!! note "Note"
    Since v4.3.0, **Strict Rules** are used by default for better security.

#### Strict Rules

!!! success "Available from version 4.2.0"

The **Strict Rules** don't use implicit type conversion.

#### Traditional Rules

!!! important "Important"
    Traditional Rules exist only for backward compatibility. Do not use them in new projects. Even if you are already using them, we recommend switching to Strict Rules.

!!! warning "Warning"
    When validating data that contains non-string values, such as JSON data, you should use **Strict Rules**.

The **Traditional Rules** implicitly assume that string values are validated, and the input value may be converted implicitly to a string value. It works for most basic cases like validating POST data.

However, for example, if you use JSON input data, it may be of type bool/null/array. When you validate the boolean `true`, it is converted to the string `'1'` with the Traditional rule classes. If you validate it with the `integer` rule, `'1'` passes the validation.

#### Using Traditional Rules

!!! warning "Warning"
    The **Traditional Rules** are provided for backward compatibility only. They may not validate non-string values correctly and need not be used in new projects.

If you want to use traditional rules, you need to change the rule classes in **app/Config/Validation.php**:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Validation\CreditCardRules;
use CodeIgniter\Validation\FileRules;
use CodeIgniter\Validation\FormatRules;
use CodeIgniter\Validation\Rules;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var list<string>
     */
    public array $ruleSets = [
        CreditCardRules::class,
        FileRules::class,
        FormatRules::class,
        Rules::class,
    ];

    // ...
}
```

## Loading the Library

The library is loaded as a service named **validation**:

```php
$validation = service('validation');
```

This automatically loads the `Config\Validation` file, which contains settings for including multiple Rulesets, and collections of rules that can be easily reused.

!!! note "Note"
    You may never need to use this method, as both the [Controller](../incoming/controllers.md) and the [Model](../models/model.md) provide methods to make validation even easier.

## How Validation Works

- The validation never changes the data to be validated.
- The validation checks each field in turn according to the Validation Rules you set. If any rule returns false, the check for that field ends there.
- The Format Rules do not permit an empty string. If you want to permit an empty string, add the `permit_empty` rule.
- If a field does not exist in the data to be validated, the value is interpreted as `null`. If you want to check that the field exists, add the `field_exists` rule.

!!! note "Note"
    The `field_exists` rule can be used since v4.5.0.

### Allowing Null Values

!!! success "Available from version 4.8.0"

Use `permit_null` when a field may be missing or explicitly set to `null`. For example, an API can let a client omit a date to leave it unchanged or send `null` to clear it.

```php
$validation = service('validation');
$validation->setRules([
    'published_at' => 'permit_null|valid_date[Y-m-d]',
    'expires_at'   => 'field_exists|permit_null|valid_date[Y-m-d]',
]);
```

Both fields accept a date or `null`. The client must include the `expires_at` key. After successful validation, `getValidated()` preserves explicit `null` values and omits missing keys.

For a missing or `null` value, `permit_null` skips all rules except `field_exists`, `required`, `required_with`, and `required_without`, regardless of rule order. If you also use `if_exist`, a missing field skips validation entirely.

Other values, including `false`, empty strings, and empty arrays, go through the remaining rules. For example, an empty string fails the date check above. If you combine `permit_empty` and `permit_null`, the broader `permit_empty` behavior takes precedence.

For optional file uploads, omit the `uploaded` rule. Using `permit_null` can skip validation even when a file was uploaded. See [Rules for File Uploads](#rules-for-file-uploads).

## Setting Validation Rules

CodeIgniter lets you set as many validation rules as you need for a given field, cascading them in order. To set validation rules, you will use the `setRule()`, `setRules()`, or `withRequest()` methods.

### Setting a Single Rule

#### setRule()

This method sets a single rule. It has the method signature:

```
setRule(string $field, ?string $label, array|string $rules[, array $errors = []])
```

The `$rules` parameter takes in either a pipe-delimited list of rules or an array collection of rules:

```php
$validation->setRule('username', 'Username', 'required|max_length[30]|min_length[3]');
$validation->setRule('password', 'Password', ['required', 'max_length[255]', 'min_length[8]', 'alpha_numeric_punct']);
```

The value you pass to `$field` must match the key of any data array that is sent in. If the data is taken directly from `$_POST`, then it must be an exact match for the form input name.

!!! warning "Warning"
    Prior to v4.2.0, this method's third parameter, `$rules`, was typehinted to accept `string`. In v4.2.0 and after, the typehint was removed to allow arrays, too. To avoid LSP being broken in extending classes overriding this method, the child class's method should also be modified to remove the typehint.

### Setting Multiple Rules

#### setRules()

Like `setRule()`, but accepts an array of field names and their rules:

```php
$validation->setRules([
    'username' => 'required|max_length[30]',
    'password' => 'required|max_length[255]|min_length[10]',
]);
// or
$validation->setRules([
    'username' => ['required', 'max_length[30]'],
    'password' => ['required', 'max_length[255]', 'min_length[10]'],
]);
```

To give a labeled error message, you can set it up as follows:

```php
$validation->setRules([
    'username' => ['label' => 'Username', 'rules' => 'required|max_length[30]'],
    'password' => ['label' => 'Password', 'rules' => 'required|max_length[255]|min_length[10]'],
]);
// or
$validation->setRules([
    'username' => ['label' => 'Username', 'rules' => 'required|max_length[30]'],
    'password' => ['label' => 'Password', 'rules' => ['required', 'max_length[255]', 'min_length[10]']],
]);
```

!!! note "Note"
    `setRules()` will overwrite any rules that were set previously. To add more than one rule to an existing set of rules, use `setRule()` multiple times.

### Setting Rules for Array Data

If your data is in a nested associative array, you can use "dot array syntax" to easily validate your data:

```php
/*
 * The data to test:
 * [
 *     'contacts' => [
 *         'name' => 'Joe Smith',
 *         'friends' => [
 *             [
 *                 'name' => 'Fred Flinstone',
 *             ],
 *             [
 *                 'name' => 'Wilma',
 *             ],
 *         ]
 *     ]
 * ]
 */

// Joe Smith
$validation->setRules([
    'contacts.name' => 'required|max_length[60]',
]);
```

You can use the `*` wildcard symbol to match any one level of the array, including empty keys, keys containing dots, and keys whose value is an array:

```php
// Fred Flintsone & Wilma
$validation->setRules([
    'contacts.friends.*.name' => 'required|max_length[60]',
]);
```

!!! note "Note"
    Prior to v4.4.4, due to a bug, the wildcard `*` validated data in incorrect dimensions. See [Upgrading](../installation/upgrade_444.md#validation-with-dot-array-syntax) for details.

The "dot array syntax" can also be useful when you have single-dimension array data. For example, data returned by a multi-select dropdown:

```php
/*
 * The data to test:
 * [
 *     'user_ids' => [
 *         1,
 *         2,
 *         3,
 *     ]
 * ]
 */

// Rule
$validation->setRules([
    'user_ids.*' => 'required|max_length[19]',
]);
```

### withRequest()

!!! important "Important"
    This method exists only for backward compatibility. Do not use it in new projects. Even if you are already using it, we recommend that you use another, more appropriate method.

!!! warning "Warning"
    If you want to validate POST data only, don't use `withRequest()`. This method uses [$request->getVar()](../incoming/incomingrequest.md#getting-data) which returns `$_GET`, `$_POST` or `$_COOKIE` data in that order (depending on **php.ini** [request-order](https://www.php.net/manual/en/ini.core.php#ini.request-order)). Newer values override older values. POST values may be overridden by the cookies if they have the same name.

One of the most common times you will use the validation library is when validating data that was input from an HTTP Request. If desired, you can pass an instance of the current Request object and it will take all of the input data and set it as the data to be validated:

```php
$validation = service('validation');
$request    = service('request');

if ($validation->withRequest($request)->run()) {
    // If you use the input data, you should get it from the getValidated() method.
    // Otherwise you may create a vulnerability.
    $validData = $validation->getValidated();

    // ...
}
```

!!! warning "Warning"
    When you use this method, you should use the [getValidated()](#getting-validated-data) method to get the validated data. Because this method gets JSON data from [$request->getJSON()](../incoming/incomingrequest.md#getting-json-data) when the request is a JSON request (`Content-Type: application/json`), or gets raw data from [$request->getRawInput()](../incoming/incomingrequest.md#retrieving-raw-data-put-patch-delete-query) when the request is a PUT, PATCH, DELETE, or QUERY request and is not an HTML form post (`Content-Type: multipart/form-data`), or gets data from [$request->getVar()](../incoming/incomingrequest.md#getting-data), and an attacker could change what data is validated.

!!! note "Note"
    The [getValidated()](#getting-validated-data) method can be used since v4.4.0.

## Working with Validation

### Running Validation

The `run()` method runs validation. It has the method signature:

```
run(?array $data = null, ?string $group = null, ?string $dbGroup = null): bool
```

The `$data` is an array of data to validate. The optional second parameter `$group` is the [predefined group of rules](#how-to-save-your-rules) to apply. The optional third parameter `$dbGroup` is the database group to use.

This method returns true if the validation is successful.

```php
if (! $validation->run($data)) {
    // handle validation errors
}
// or
if (! $validation->run($data, 'signup')) {
    // handle validation errors
}
```

### Running Multiple Validations

!!! note "Note"
    The `run()` method will not reset the error state. Should a previous run fail, `run()` will always return false and `getErrors()` will return all previous errors until explicitly reset.

If you intend to run multiple validations, for instance on different data sets or with different rules after one another, you might need to call `$validation->reset()` before each run to get rid of errors from the previous run. Be aware that `reset()` will invalidate any data, rule or custom error you previously set, so `setRules()`, `setRuleGroup()` etc. need to be repeated:

```php
foreach ($userAccounts as $user) {
    $validation->reset();
    $validation->setRules($userAccountRules);

    if (! $validation->run($user)) {
        // handle validation errors
    }
}
```

### Validating 1 Value

The `check()` method validates one value against the rules. The first parameter `$value` is the value to validate. The second parameter `$rule` holds the validation rules. The optional third parameter `$errors` is the custom error message.

```php
if ($validation->check($value, 'required')) {
    // $value is valid.
}
```

!!! note "Note"
    Prior to v4.4.0, this method's second parameter, `$rule`, was typehinted to accept `string`. In v4.4.0 and after, the typehint was removed to allow arrays, too.

!!! note "Note"
    This method calls the `setRule()` method to set the rules internally.

### Getting Validated Data

!!! success "Available from version 4.4.0"

The actual validated data can be retrieved with the `getValidated()` method. This method returns an array of only those elements that have been validated by the validation rules.

```php
$validation = service('validation');
$validation->setRules([
    'username' => 'required',
    'password' => 'required|min_length[10]',
]);

$data = [
    'username'   => 'john',
    'password'   => 'BPi-$Swu7U5lm$dX',
    'csrf_token' => '8b9218a55906f9dcc1dc263dce7f005a',
];

if ($validation->run($data)) {
    $validatedData = $validation->getValidated();
    // $validatedData = [
    //     'username' => 'john',
    //     'password' => 'BPi-$Swu7U5lm$dX',
    // ];
}
```

```php
// In Controller.

if (! $this->validateData($data, [
    'username' => 'required',
    'password' => 'required|min_length[10]',
])) {
    // The validation failed.
    return view('login', [
        'errors' => $this->validator->getErrors(),
    ]);
}

// The validation was successful.

// Get the validated data.
$validData = $this->validator->getValidated();
```

#### Typed Validated Input

`getValidatedInput()` returns the same validated data as a `CodeIgniter\Input\ValidatedInput` object. Use it after validation succeeds when you want to read common controller values as strings, integers, floats, booleans, arrays, dates, or enums:

!!! success "Available from version 4.8.0"

```php
use App\Enums\PostStatus;

$validation = service('validation');
$validation->setRules([
    'title'        => 'required|string',
    'page'         => 'if_exist|valid_integer',
    'rating'       => 'permit_null|valid_float',
    'active'       => 'field_exists|permit_null|valid_boolean',
    'tags'         => 'if_exist|is_array',
    'published_at' => 'if_exist|valid_date[Y-m-d]',
    'status'       => 'if_exist|in_list[draft,published]',
]);

$data = [
    'title'        => 'Hello World',
    'page'         => '2',
    'rating'       => null,
    'active'       => false,
    'tags'         => ['php', 'codeigniter'],
    'published_at' => '2026-05-04',
    'status'       => 'published',
];

if (! $validation->run($data)) {
    // The validation failed.
    return;
}

$input = $validation->getValidatedInput();

$title       = $input->string('title');
$page        = $input->integer('page', 1);
$rating      = $input->float('rating', 0.0);
$active      = $input->boolean('active');
$tags        = $input->array('tags', []);
$publishedAt = $input->date('published_at', 'Y-m-d');
$status      = $input->enum('status', PostStatus::class, PostStatus::DRAFT);
```

Validation decides whether input is acceptable. The typed input object only helps you consume values that already passed validation. If a present value cannot be read as the requested type, an `InvalidArgumentException` is thrown. This usually means the validation rules and the expected type do not match.

`ValidatedInput` extends `CodeIgniter\Input\InputData`. This keeps generic typed input access reusable while adding validation-specific readers for dates and enums. `InputData` is fallback-friendly for raw input; `ValidatedInput` is strict because it represents data that has already passed validation.

The typed input object has the following methods:

All methods support dot-array syntax for nested validated data.

- `get($key, $default = null)` returns the raw validated value. If the field is missing, it returns the default value.
- `has($key)` returns whether the field exists in the validated data, even if its value is `null`.
- `string($key, $default = null)` returns `string|null`. If the field is missing, it returns the default value or `null`.
- `integer($key, $default = null)` returns `int|null`. If the field is missing, it returns the default value or `null`.
- `float($key, $default = null)` returns `float|null`. If the field is missing, it returns the default value or `null`.
- `boolean($key, $default = null)` returns `bool|null`. If the field is missing, it returns the default value or `null`.
- `array($key, $default = null)` returns `array|null`. If the field is missing, it returns the default value or `null`.
- `date($key, $format = null, $timezone = null, $default = null)` returns `CodeIgniter\I18n\Time` or `null`. If the field is missing, it returns the default value or `null`. Pass a format when the value should be parsed with a specific date format. The default value must be `null` or a `CodeIgniter\I18n\Time` instance.
- `enum($key, $enumClass, $default = null)` returns an enum instance or `null`. The default value must be `null` or an instance of the requested enum class.

The rules `valid_integer`, `valid_float`, and `valid_boolean` behave identically in [Traditional and Strict Rules](#traditional-and-strict-rules). They use the same parsing logic as the corresponding typed methods. Validation preserves the original value, so `$validation->getValidated()['page']` is the string `"2"` and `$input->integer('page')` returns the integer `2`.

- `if_exist|valid_integer` allows you to omit `page`. If you supply `null`, validation fails.
- [`permit_null`](#allowing-null-values) allows you to omit `rating` or set it to `null`. In the example, `$input->float('rating', 0.0)` returns `null`. It returns the default `0.0` only when the key is missing.
- `field_exists|permit_null|valid_boolean` requires the `active` key and accepts both `null` and `false`. The `required` rule considers `false` empty.

With `permit_empty`, a value such as `""` can skip validation and then cause `integer()` to throw.

The `date()` method only parses the value. Use a rule such as `valid_date[Y-m-d]` to enforce the expected date format.

The `enum()` method accepts PHP enum class names. Backed enums are matched by their backing value, while unit enums are matched by case name.

The `boolean()` method uses PHP's boolean validation behavior, so common form values like `"1"`, `"0"`, `"true"`, `"false"`, `"yes"`, `"no"`, `"on"`, and `"off"` are accepted.

### Saving Sets of Validation Rules to the Config File

A nice feature of the Validation class is that it permits you to store all your validation rules for your entire application in a config file. You organize the rules into "groups". You can specify a different group every time you run the validation.

#### How to Save Your Rules

To store your validation rules, simply create a new public property in the `Config\Validation` class with the name of your group. This element will hold an array with your validation rules. As shown earlier, the validation array will have this prototype:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var array<string, array<string, mixed>|string>
     */
    public array $signup = [
        'username'     => 'required|max_length[30]',
        'password'     => 'required|max_length[255]',
        'pass_confirm' => 'required|max_length[255]|matches[password]',
        'email'        => 'required|max_length[254]|valid_email',
    ];

    // ...
}
```

#### How to Specify Rule Group

You can specify the group to use when you call the `run()` method:

```php
$validation->run($data, 'signup');
```

#### How to Save Error Messages

You can also store custom error messages in this configuration file by naming the property the same as the group, with `_errors` appended. These will automatically be used for any errors when this group is used:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var array<string, array<string, mixed>|string>
     */
    public array $signup = [
        'username'     => 'required|max_length[30]',
        'password'     => 'required|max_length[255]',
        'pass_confirm' => 'required|max_length[255]|matches[password]',
        'email'        => 'required|max_length[254]|valid_email',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    public array $signup_errors = [
        'username' => [
            'required' => 'You must choose a username.',
        ],
        'email' => [
            'valid_email' => 'Please check the Email field. It does not appear to be valid.',
        ],
    ];

    // ...
}
```

Or pass all settings in an array:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var array<string, array<string, mixed>|string>
     */
    public array $signup = [
        'username' => [
            'rules'  => 'required|max_length[30]',
            'errors' => [
                'required' => 'You must choose a Username.',
            ],
        ],
        'email' => [
            'rules'  => 'required|max_length[254]|valid_email',
            'errors' => [
                'valid_email' => 'Please check the Email field. It does not appear to be valid.',
            ],
        ],
    ];

    // ...
}
```

See [Setting Custom Error Messages](#setting-custom-error-messages) for details on the formatting of the array.

#### Getting & Setting Rule Groups

##### Get Rule Group

This method gets a rule group from the validation configuration:

```php
$validation->getRuleGroup('signup');
```

##### Set Rule Group

This method sets a rule group from the validation configuration to the validation service:

```php
$validation->setRuleGroup('signup');
```

### Validation Placeholders

The Validation class provides a simple method to replace parts of your rules based on data that's being passed into it. This sounds fairly obscure but can be especially handy with the `is_unique` validation rule.

Placeholders are simply the name of the field (or array key) that was passed in as `$data` surrounded by curly brackets. This will be replaced by the **value** of the matched incoming field. An example should clarify this:

```php
$validation->setRules([
    'id'    => 'max_length[19]|is_natural_no_zero',
    'email' => 'required|max_length[254]|valid_email|is_unique[users.email,id,{id}]',
]);
```

!!! warning "Warning"
    Since v4.3.5, you must set the validation rules for the placeholder field (the `id` field in the sample code above) for security reasons, because attackers can send any data to your application.

This set of rules states that the email address should be unique in the database, except for the row that has an id matching the placeholder's value. Assuming that the form POST data had the following:

```php
$_POST = [
    'id'    => 4,
    'email' => 'foo@example.com',
];
```

then the `{id}` placeholder would be replaced with the number **4**, giving this revised rule:

```php
$validation->setRules([
    'id'    => 'max_length[19]|is_natural_no_zero',
    'email' => 'required|max_length[254]|valid_email|is_unique[users.email,id,4]',
]);
```

So it will ignore the row in the database that has `id=4` when it verifies the email is unique.

!!! note "Note"
    Since v4.3.5, if the placeholder (`id`) value does not pass the validation, the placeholder would not be replaced.

!!! note "Note"
    Since v4.8.0, a placeholder in `is_unique` or `is_not_unique` may refer to a field that holds a [`BinaryValue`](../database/queries.md#binary-values), such as a binary primary key. The value is not written into the rule string; the rule reads it from the data. Other rules cannot use a placeholder for a binary field. See [Rules for Binary Values](#rules-for-binary-values).

This can also be used to create more dynamic rules at runtime, as long as you take care that any dynamic keys passed in don't conflict with your form data.

## Working with Errors

The Validation library provides several methods to help you set error messages, provide custom error messages, and retrieve one or more errors to display.

By default, error messages are derived from language strings in **system/Language/en/Validation.php**, where each rule has an entry. In case you want to change a message default, create a file **app/Language/en/Validation.php** (and/or the corresponding folder of the locale you use in place of/besides `en`) and place in it keys and values of those error messages for which you want different defaults.

### Setting Custom Error Messages

Both the `setRule()` and `setRules()` methods can accept an array of custom messages that will be used as errors specific to each field as their last parameter. This allows for a very pleasant experience for the user since the errors are tailored to each instance. If no custom error message is provided, the default value will be used.

There are two ways to provide custom error messages.

As the last parameter:

```php
$validation->setRules(
    [
        'username' => 'required|max_length[30]|is_unique[users.username]',
        'password' => 'required|max_length[254]|min_length[10]',
    ],
    [   // Errors
        'username' => [
            'required' => 'All accounts must have usernames provided',
        ],
        'password' => [
            'min_length' => 'Your password is too short. You want to get hacked?',
        ],
    ],
);
```

Or in a labeled style:

```php
$validation->setRules([
    'username' => [
        'label'  => 'Username',
        'rules'  => 'required|max_length[30]|is_unique[users.username]',
        'errors' => [
            'required' => 'All accounts must have {field} provided',
        ],
    ],
    'password' => [
        'label'  => 'Password',
        'rules'  => 'required|max_length[255]|min_length[10]',
        'errors' => [
            'min_length' => 'Your {field} is too short. You want to get hacked?',
        ],
    ],
]);
```

If you'd like to include a field's "human" name, or the optional parameter some rules allow for (such as max_length), or the value that was validated, you can add the `{field}`, `{param}` and `{value}` tags to your message, respectively:

```
'min_length' => 'Supplied value ({value}) for {field} must have at least {param} characters.'
```

On a field with the human name Username and a rule of `min_length[6]` with a value of "Pizza", an error would display: "Supplied value (Pizza) for Username must have at least 6 characters."

!!! warning "Warning"
    If you get the error messages with `getErrors()` or `getError()`, the messages are not HTML-escaped. If you use user input data like `({value})` to make the error message, it might contain HTML tags. If you don't escape the messages before displaying them, XSS attacks are possible.

!!! note "Note"
    When using label-style error messages, if you pass the second parameter to `setRules()`, it will be overwritten with the value of the first parameter.

### Translation of Messages and Validation Labels

To use translated strings from language files, we can simply use the dot syntax. Let's say we have a file with translations located here: **app/Language/en/Rules.php**. We can simply use the language lines defined in this file, like this:

```php
$validation->setRules([
    'username' => [
        'label'  => 'Rules.username',
        'rules'  => 'required|max_length[30]|is_unique[users.username]',
        'errors' => [
            'required' => 'Rules.username.required',
        ],
    ],
    'password' => [
        'label'  => 'Rules.password',
        'rules'  => 'required|max_length[255]|min_length[10]',
        'errors' => [
            'min_length' => 'Rules.password.min_length',
        ],
    ],
]);
```

### Getting All Errors

If you need to retrieve all error messages for failed fields, you can use the `getErrors()` method:

```php
$errors = $validation->getErrors();
/*
 * Produces:
 * [
 *     'field1' => 'error message',
 *     'field2' => 'error message',
 * ]
 */
```

If no errors exist, an empty array will be returned.

When using a wildcard (`*`), the error will point to a specific field, replacing the asterisk with the appropriate key/keys. Dots and backslashes in matched keys are escaped as `\.` and `\\` in the error key:

```
// for data
'contacts' => [
    'friends' => [
        [
            'name' => 'Fred Flintstone',
        ],
        [
            'name' => '',
        ],
    ]
]

// rule
'contacts.friends.*.name' => 'required'

// error will be
'contacts.friends.1.name' => 'The contacts.friends.*.name field is required.'
```

### Getting a Single Error

You can retrieve the error for a single field with the `getError()` method. The only parameter is the field name:

```php
$error = $validation->getError('username');
```

If no error exists, an empty string will be returned.

!!! note "Note"
    When using a wildcard, all found errors that match the mask will be combined into one line separated by the EOL character.

### Check If Error Exists

You can check to see if an error exists with the `hasError()` method. The only parameter is the field name:

```php
if ($validation->hasError('username')) {
    echo $validation->getError('username');
}
```

When specifying a field with a wildcard, all errors matching the mask will be checked:

```php
/*
 * For errors:
 * [
 *     'foo.0.bar'   => 'Error',
 *     'foo.baz.bar' => 'Error',
 * ]
 */

// returns true
$validation->hasError('foo.*.bar');
```

### Redirect and Validation Errors

PHP shares nothing between requests. So when you redirect if a validation fails, there will be no validation errors in the redirected request because the validation has run in the previous request.

In that case, you need to use the Form helper functions `validation_errors()`, `validation_list_errors()` and `validation_show_error()`. These functions check the validation errors that are stored in the session.

To store the validation errors in the session, you need to use `withInput()` with `redirect()`:

```php
// In Controller.
if (! $this->validateData($data, $rules)) {
    return redirect()->back()->withInput();
}
```

## Customizing Error Display

When you call `$validation->listErrors()` or `$validation->showError()`, it loads a view file in the background that determines how the errors are displayed. By default, they display with a class of `errors` on the wrapping div. You can easily create new views and use them throughout your application.

### Creating the Views

The first step is to create custom views. These can be placed anywhere that the `view()` method can locate them, which means the standard View directory or any namespaced View folder will work. For example, you could create a new view at **app/Views/\_errors_list.php**:

```php
<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul>
        <?php foreach ($errors as $error): ?>
            <li><?= esc($error) ?></li>
        <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>
```

An array named `$errors` is available within the view that contains a list of the errors, where the key is the name of the field that had the error, and the value is the error message, like this:

```php
$errors = [
    'username' => 'The username field must be unique.',
    'email'    => 'You must provide a valid email address.',
];
```

There are actually two types of views that you can create. The first has an array of all of the errors, and is what we just looked at. The other type is simpler, and only contains a single variable, `$error`, that contains the error message. This is used with the `showError()` method where a field must be specified:

```
<span class="help-block"><?= esc($error) ?></span>
```

### Configuration

Once you have your views created, you need to let the Validation library know about them. Open **app/Config/Validation.php**. Inside, you'll find the `$templates` property where you can list as many custom views as you want, and provide a short alias they can be referenced by. If we were to add our example file from above, it would look something like:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var array<string, string>
     */
    public array $templates = [
        'list'    => 'CodeIgniter\Validation\Views\list',
        'single'  => 'CodeIgniter\Validation\Views\single',
        'my_list' => '_errors_list',
    ];

    // ...
}
```

### Specifying the Template

You can specify the template to use by passing its alias as the first parameter in `listErrors()`:

```
<?= $validation->listErrors('my_list') ?>
```

When showing field-specific errors, you can pass the alias as the second parameter to the `showError()` method, right after the name of the field the error should belong to:

```
<?= $validation->showError('username', 'my_single') ?>
```

## Form Requests

!!! success "Available from version 4.8.0"

For a higher-level approach that encapsulates validation rules, custom error messages, and authorization logic in a dedicated class, see [Form Requests](../incoming/form_requests.md).

## Creating Custom Rules

### Using Rule Classes

Rules are stored within simple, namespaced classes. They can be stored in any location you would like, as long as the autoloader can find them. These files are called RuleSets.

#### Adding a RuleSet

To add a new RuleSet, edit **app/Config/Validation.php** and add the new file to the `$ruleSets` array:

```php
<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Validation\CreditCardRules;
use CodeIgniter\Validation\FileRules;
use CodeIgniter\Validation\FormatRules;
use CodeIgniter\Validation\Rules;

class Validation extends BaseConfig
{
    // ...

    /**
     * @var list<string>
     */
    public array $ruleSets = [
        Rules::class,
        FormatRules::class,
        FileRules::class,
        CreditCardRules::class,
    ];

    // ...
}
```

You can add it as either a simple string with the fully qualified class name, or using the `::class` suffix as shown above. The primary benefit of using the `::class` suffix is that it provides some extra navigation capabilities in more advanced IDEs.

#### Creating a Rule Class

Within the file itself, each method is a rule and must accept a value to validate as the first parameter, and must return a boolean true or false value signifying true if it passed the test or false if it did not:

```php
<?php

class MyRules
{
    public function even(mixed $value): bool
    {
        return (int) $value % 2 === 0;
    }
}
```

By default, the system will look within **system/Language/en/Validation.php** for the language strings used within errors. To provide default error messages for your custom rules, you may place them in **app/Language/en/Validation.php** (and/or the corresponding folder of the locale you use in place of `en`). Also, in case you want to use some other language string file in place of the default **Validation.php**, you may provide error messages by accepting an `&$error` variable by reference in the second (or, in case your rule needs to work with parameters, as described below – the fourth) parameter:

```php
<?php

class MyRules
{
    /**
     * @param-out string|null $error
     */
    public function even(mixed $value, ?string &$error = null): bool
    {
        if (is_int($value) && $value % 2 !== 0) {
            $error = lang('myerrors.evenError');
            // You can also use {field}, {param}, and {value} placeholders:
            // $error = 'The value of {field} is not even.';

            return false;
        }

        return true;
    }
}
```

!!! note "Note"
    Since v4.8.0, the `{field}`, `{param}`, and `{value}` placeholders are supported in `$error` messages and will be replaced with the field's human-readable label (or field name if no label is set), the rule parameter, and the submitted value respectively.

#### Using a Custom Rule

Your new custom rule could now be used just like any other rule:

```php
$validation->setRules([
    'foo' => 'required|max_length[19]|even',
]);
```

#### Allowing Parameters

If your method needs to work with parameters, the function will need a minimum of three parameters:

1.  the value to validate (`$value`)
2.  the parameter string (`$params`)
3.  an array with all of the data that was submitted with the form (`$data`)
4.  (optional) a custom error string (`&$error`), just as described above.

!!! warning "Warning"
    The field values in `$data` are unvalidated (or may be invalid). Using unvalidated input data is a source of vulnerability. You must perform the necessary validation within your custom rules before using the data in `$data`.

The `$data` array is especially handy for rules like `required_with` that need to check the value of another submitted field to base its result on:

```php
<?php

class MyRules
{
    /**
     * @param array<string, mixed> $data
     */
    public function required_with(mixed $value, string $params, array $data): bool
    {
        $params = explode(',', $params);

        // If the field is present we can safely assume that
        // the field is here, no matter whether the corresponding
        // search field is present or not.
        $present = $this->required($value ?? '');

        if ($present) {
            return true;
        }

        // Still here? Then we fail this test if
        // any of the fields are present in $data
        // as $fields in the list
        $requiredFields = [];

        foreach ($params as $field) {
            if (array_key_exists($field, $data)) {
                $requiredFields[] = $field;
            }
        }

        // Remove any keys with empty values since, that means they
        // weren't truly there, as far as this is concerned.
        $requiredFields = array_filter($requiredFields, static fn ($item) => ($data[$item] ?? '') !== '');

        return $requiredFields === [];
    }
}
```

### Using Closure Rule

!!! success "Available from version 4.3.0"

If you only need the functionality of a custom rule once throughout your application, you may use a closure instead of a rule class.

You need to use an array for validation rules:

```php
$validation->setRules(
    [
        'foo' => [
            'required',
            static fn ($value) => (int) $value % 2 === 0,
        ],
    ],
    [
        // Errors
        'foo' => [
            // Specify the array key for the closure rule.
            1 => 'The value is not even.',
        ],
    ],
);

if (! $validation->run($data)) {
    // handle validation errors
}
```

You must set the error message for the closure rule. When you specify the error message, set the array key for the closure rule. In the above code, the `required` rule has the key `0`, and the closure has `1`.

Or you can use the following parameters:

```php
$validation->setRules([
    'foo' => [
        'required',
        static function ($value, $data, &$error, $field) {
            if ((int) $value % 2 === 0) {
                return true;
            }

            $error = 'The value of {field} is not even.';

            return false;
        },
    ],
]);
```

For a wildcard rule, `$field` passed to a custom rule identifies the matched field, but it is not always a valid `dot_array_search()` path. Empty array keys, keys containing backslashes, and keys ending in a space or `*` may be interpreted differently by that helper. If a custom rule compares related fields, inspect `$data` structurally or reject unsupported keys before using a related value for a security decision.

!!! note "Note"
    Since v4.8.0, the `{field}`, `{param}`, and `{value}` placeholders are supported in `$error` messages and will be replaced with the field's human-readable label (or field name if no label is set), the rule parameter, and the submitted value respectively.

### Using Callable Rule

!!! success "Available from version 4.5.0"

If you would like to use an array callback as a rule, you may use it instead of a Closure Rule.

You need to use an array for validation rules:

```php
namespace App\Controllers;

class Form extends BaseController
{
    // Define a custom validation rule.
    public function _ruleEven($value): bool
    {
        return (int) $value % 2 === 0;
    }

    public function process()
    {
        // ...

        $validation = service('validation');
        $validation->setRules(
            [
                'foo' => [
                    'required',
                    // Specify the method in this controller as a rule.
                    [$this, '_ruleEven'],
                ],
            ],
            [
                // Errors
                'foo' => [
                    // Specify the array key for the callable rule.
                    1 => 'The value is not even.',
                ],
            ],
        );

        if (! $validation->run($data)) {
            // handle validation errors
        }

        // ...
    }
}
```

You must set the error message for the callable rule. When you specify the error message, set the array key for the callable rule. In the above code, the `required` rule has the key `0`, and the callable has `1`.

Or you can use the following parameters:

```php
namespace App\Controllers;

use Config\Services;

class Form extends BaseController
{
    // Define a custom validation rule.
    public function _ruleEven($value, $data, &$error, $field): bool
    {
        if ((int) $value % 2 === 0) {
            return true;
        }

        $error = 'The value of {field} is not even.';

        return false;
    }

    // ...
}
```

!!! note "Note"
    Since v4.8.0, the `{field}`, `{param}`, and `{value}` placeholders are supported in `$error` messages and will be replaced with the field's human-readable label (or field name if no label is set), the rule parameter, and the submitted value respectively.

## Available Rules

!!! note "Note"
    A rule is a string, so there must be **no spaces** between the parameters, especially for the `is_unique` rule. There can be no spaces before and after `ignore_value`.

```php
// is_unique[table.field,ignore_field,ignore_value]

$validation->setRules([
    'name' => "max_length[36]|is_unique[supplier.name,uuid, {$uuid}]", // is not ok
    'name' => "max_length[36]|is_unique[supplier.name,uuid,{$uuid} ]", // is not ok
    'name' => "max_length[36]|is_unique[supplier.name,uuid,{$uuid}]",  // is ok
    'name' => 'max_length[36]|is_unique[supplier.name,uuid,{uuid}]',   // is ok - see "Validation Placeholders"
]);
// Warning: If `$uuid` is a user input, be sure to validate the format of the value before using it.
// Otherwise, it is vulnerable.
```

### Rules for General Use

The following is a list of all the native rules that are available to use:

!!! note "Note"
    Only some rules support binary data. See [Rules for Binary Values](#rules-for-binary-values).

| Rule | Parameter | Description | Example |
|----|----|----|----|
| alpha | No | Fails if field has anything other than alphabetic characters in ASCII or is empty. |  |
| alpha_dash | No | Fails if field contains anything other than alphanumeric characters, underscores or dashes in ASCII or is empty. |  |
| alpha_numeric | No | Fails if field contains anything other than alphanumeric characters in ASCII or is empty. |  |
| alpha_numeric_punct | No | Fails if field contains anything other than alphanumeric, space, or this limited set of punctuation characters: `~` (tilde), `!` (exclamation), `#` (number), `$` (dollar), `%` (percent), `&` (ampersand), `*` (asterisk), `-` (dash), `_` (underscore), `+` (plus), `=` (equals), `|` (vertical bar), `:` (colon), `.` (period) or is empty. |  |
| alpha_numeric_space | No | Fails if field contains anything other than alphanumeric or space characters in ASCII or is empty. |  |
| alpha_space | No | Fails if field contains anything other than alphabetic characters or spaces in ASCII or is empty. |  |
| decimal | No | Fails if field contains anything other than a decimal number. Also accepts a `+` or `-` sign for the number. |  |
| differs | Yes | Fails if field does not differ from the one in the parameter. | `differs[field_name]` |
| exact_length | Yes | Fails if field length is not exactly the parameter value. One or more comma-separated values are possible. | `exact_length[5]` or `exact_length[5,8,12]` |
| field_exists | Yes | Fails if field does not exist. (This rule was added in v4.5.0.) |  |
| greater_than | Yes | Fails if field is less than or equal to the parameter value or not numeric. | `greater_than[8]` |
| greater_than_equal_to | Yes | Fails if field is less than the parameter value, or not numeric. | `greater_than_equal_to[5]` |
| hex | No | Fails if field contains anything other than hexadecimal characters. |  |
| if_exist | No | If this rule is present, validation will check the field only when the field key exists in the data to validate. |  |
| in_list | Yes | Fails if field is not within a predetermined list. | `in_list[red,blue,green]` |
| integer | No | Fails if field contains anything other than an integer. |  |
| is_natural | No | Fails if field contains anything other than a natural number: `0`, `1`, `2`, `3`, etc. |  |
| is_natural_no_zero | No | Fails if field contains anything other than a natural number, except zero: `1`, `2`, `3`, etc. |  |
| is_not_unique | Yes | Checks the database to see if the given value exists. Can ignore records by field/value to filter (currently accepts only one filter). (Since v4.6.0, you can optionally pass the dbGroup as a parameter) | `is_not_unique[table.field,where_field,where_value]` or `is_not_unique[dbGroup.table.field,where_field,where_value]` |
| is_unique | Yes | Checks if this field value exists in the database. Optionally set a column and value to ignore, useful when updating records to ignore itself. (Since v4.6.0, you can optionally pass the dbGroup as a parameter) | `is_unique[table.field,ignore_field,ignore_value]` or `is_unique[dbGroup.table.field,ignore_field,ignore_value]` |
| less_than | Yes | Fails if field is greater than or equal to the parameter value or not numeric. | `less_than[8]` |
| less_than_equal_to | Yes | Fails if field is greater than the parameter value or not numeric. | `less_than_equal_to[8]` |
| matches | Yes | The value must match the value of the field in the parameter. | `matches[field]` |
| max_length | Yes | Fails if field is longer than the parameter value. | `max_length[8]` |
| min_length | Yes | Fails if field is shorter than the parameter value. | `min_length[3]` |
| not_in_list | Yes | Fails if field is within a predetermined list. | `not_in_list[red,blue,green]` |
| numeric | No | Fails if field contains anything other than numeric characters. |  |
| permit_empty | No | Allows the field to receive an empty array, empty string, null or false. On success, it skips all other validation rules except for required_with and required_without. |  |
| permit_null | No | Allows a missing field or `null` while respecting presence requirements. See [Allowing Null Values](#allowing-null-values). | `permit_null\|valid_email` |
| regex_match | Yes | Fails if field does not match the regular expression. **Note:** Since v4.7.0, if you're using a placeholder with this rule, you must use double braces `{{...}}` instead of single ones `{...}`. | `regex_match[/regex/]` |
| required | No | Fails if the field is an empty array, empty string, null or false. |  |
| required_with | Yes | The field is required when any of the other fields is not [empty()](https://www.php.net/manual/en/function.empty.php) in the data. | `required_with[field1,field2]` |
| required_without | Yes | The field is required when any of the other fields is [empty()](https://www.php.net/manual/en/function.empty.php) in the data. | `required_without[field1,field2]` |
| string | No | A generic alternative to the **alpha**\* rules that confirms the element is a string |  |
| timezone | No | Fails if field does not match a timezone per [timezone_identifiers_list()](https://www.php.net/manual/en/function.timezone-identifiers-list.php) |  |
| valid_base64 | No | Fails if field contains anything other than valid Base64 characters. |  |
| valid_boolean | No | Accepts booleans, integers `0` and `1`, and the strings `"0"`, `"1"`, `"true"`, `"false"`, `"yes"`, `"no"`, `"on"`, and `"off"` (case-insensitive). Rejects blank strings. Since v4.8.0. | `field_exists\|valid_boolean` |
| valid_cc_number | Yes | Verifies that the credit card number matches the format used by the specified provider. Currently supported providers are: American Express (`amex`), China Unionpay (`unionpay`), Diners Club Carte Blanche (`carteblanche`), Diners Club (`dinersclub`), Discover Card (`discover`), Interpayment (`interpayment`), JCB (`jcb`), Maestro (`maestro`), Dankort (`dankort`), NSPK MIR (`mir`), Troy (`troy`), MasterCard (`mastercard`), Visa (`visa`), UATP (`uatp`), Verve (`verve`), CIBC Convenience Card (`cibc`), Royal Bank of Canada Client Card (`rbc`), TD Canada Trust Access Card (`tdtrust`), Scotiabank Scotia Card (`scotia`), BMO ABM Card (`bmoabm`), HSBC Canada Card (`hsbc`) | `valid_cc_number[amex]` |
| valid_date | Yes | Fails if field does not contain a valid date. Any string that [strtotime()](https://www.php.net/manual/en/function.strtotime.php) accepts is valid if you don't specify an optional parameter that matches a date format. **So it is usually necessary to specify the parameter.** | `valid_date[d/m/Y]` |
| valid_email | No | Fails if field does not contain a valid email address or exceeds 254 Unicode characters. |  |
| valid_emails | No | Fails if any address in a comma-separated list is invalid or exceeds 254 Unicode characters. |  |
| valid_float | No | Accepts integers, finite floats, and strings that PHP's `FILTER_VALIDATE_FLOAT` parses as finite numbers, including scientific notation such as `"1e-5"`. Since v4.8.0. |  |
| valid_integer | No | Accepts integers and strings that pass PHP's `FILTER_VALIDATE_INT`, including surrounding whitespace. Rejects values outside the PHP integer range and strings with leading zeros such as `"007"`, which the `integer` rule accepts. Since v4.8.0. |  |
| valid_ip | Yes | Fails if the supplied IP is not valid. Accepts an optional parameter of `ipv4` or `ipv6` to specify an IP format. | `valid_ip[ipv6]` |
| valid_json | No | Fails if field does not contain a valid JSON string. |  |
| valid_url | No | Fails if field does not contain (loosely) a URL. Includes simple strings that could be hostnames, like "codeigniter". **Normally,** `valid_url_strict` **should be used.** |  |
| valid_url_strict | Yes | Fails if field does not contain a valid URL. You can optionally specify a list of valid schemes. If not specified, `http,https` are valid. This rule uses PHP's `FILTER_VALIDATE_URL`. | `valid_url_strict[https]` |

!!! note "Note"
    You can also use any native PHP functions that return boolean and permit at least one parameter, the field data to validate.

!!! important "Important"
    The Validation library **never alters the data** to validate.

### Rules for Binary Values

!!! success "Available from version 4.8.0"

Binary data is validated as a [`BinaryValue`](../database/queries.md#binary-values). A Model passes one to the rules for every field that uses the [`binary` cast](../models/model.md#binary). A plain string is always validated as text, so wrap binary data in a `BinaryValue` when you run the validation yourself.

The following rules support a `BinaryValue`:

| Rule | Behavior with a `BinaryValue` |
|----|----|
| required | Fails if the value has no bytes. Bytes are never trimmed. |
| permit_empty | Treats a value with no bytes as empty. |
| exact_length | Compares the number of bytes. |
| min_length | Compares the number of bytes. |
| max_length | Compares the number of bytes. |
| is_unique | Compares the bytes with the database column. The ignore value may be a placeholder for a binary field. |
| is_not_unique | Compares the bytes with the database column. The filter value may be a placeholder for a binary field. |
| required_with | Requires the field when any listed field is non-empty. A binary value is empty only when it has zero bytes. |
| required_without | Requires the field when any listed field is missing or empty. Both `'0'` and a single NUL byte count as non-empty binary values. |

`if_exist` checks whether the field is present, regardless of the number of bytes.

No other rule supports a `BinaryValue`. Depending on the rule, it fails or raises an error, and `matches` and `differs` compare the objects instead of their bytes. Use a [closure rule](#using-closure-rule) for any other check:

```php
<?php

use CodeIgniter\Database\BinaryValue;

$validation->setRules([
    'digest' => [
        'required',
        'exact_length[32]',
        static fn ($value): bool => $value instanceof BinaryValue && $value->getValue() !== str_repeat("\0", 32),
    ],
]);
```

A binary value cannot be written into a rule string, so use a placeholder to pass one to `is_unique` or `is_not_unique`. This ignores the row with the same binary `id` while checking that the email is unique:

```php
<?php

$validation->setRules([
    'id'    => 'required|exact_length[16]',
    'email' => 'required|valid_email|is_unique[users.email,id,{id}]',
]);
```

!!! warning "Warning"
    Limit the length of binary data that comes from user input, and place the length rule before `is_unique` or `is_not_unique` so that an oversized value never reaches the database.

!!! note "Note"
    `is_unique` and `is_not_unique` compare with equality, which Oracle does not support for `BLOB` columns. Use a `RAW` column there.

### Rules for File Uploads

!!! warning "Warning"
    Use only the file upload rules listed below. General validation rules such as `permit_empty` and `permit_null` can cause all file checks to be skipped, even when a file has been uploaded.

    To make a file upload optional, omit the `uploaded` rule.

PHP stores information about uploaded files in the `$_FILES` superglobal. File upload rules retrieve the files directly from the Request object. For this reason, specify the input name twice, once as the field to validate and again as the first parameter of each file upload rule.

```
// In the HTML
<input type="file" name="avatar">

// In the controller
$this->validateData([], [
    'avatar' => 'uploaded[avatar]|max_size[avatar,1024]',
]);
```

See also [File Upload Form Tutorial](uploaded_files.md#file-upload-form-tutorial).

| Rule | Parameter | Description | Example |
|----|----|----|----|
| uploaded | Yes | Fails if the name of the parameter does not match the name of any uploaded files. If you want the file upload to be optional (not required), do not define this rule. | `uploaded[field_name]` |
| max_size | Yes | Fails if the uploaded file is larger than the second parameter in kilobytes (kb), or if the file is larger than the allowed maximum size declared in the php.ini config file (`upload_max_filesize` directive). | `max_size[field_name,2048]` |
| max_dims | Yes | Fails if the maximum width and height of an uploaded image exceed the values. The first parameter is the field name. The second is the width, and the third is the height. Will also fail if the file cannot be determined to be an image or the upload failed with an error other than `UPLOAD_ERR_NO_FILE`. | `max_dims[field_name,300,150]` |
| min_dims | Yes | Fails if the minimum width and height of an uploaded image do not meet values. The first parameter is the field name. The second is the width, and the third is the height. Will also fail if the file cannot be determined to be an image or the upload failed with an error other than `UPLOAD_ERR_NO_FILE`. (This rule was added in v4.6.0.) | `min_dims[field_name,300,150]` |
| mime_in | Yes | Fails if the file's mime type is not one listed in the parameters. | `mime_in[field_name,image/png,image/jpeg]` |
| ext_in | Yes | Fails if the client filename's extension is not one listed in the parameters, or if the detected MIME type does not match the MIME types associated with the extension. | `ext_in[field_name,png,jpg,gif]` |
| is_image | Yes | Fails if the file cannot be determined to be an image based on the mime type. SVG (`image/svg+xml`) is considered an image. | `is_image[field_name]` |

The file validation rules apply to both single and multiple file uploads.

!!! warning "SVG uploads"
    The `is_image` rule does not sanitize SVG content. SVG files can contain scripts that may run when opened as documents on your application's origin. If you accept SVG from untrusted users, sanitize it before serving it inline, or serve it as a download or from a separate origin.

The `is_image`, `mime_in`, and `ext_in` rules check the uploaded file and its client filename, but they cannot guarantee that a web server will not execute a file saved under that name. See [Moving Files](uploaded_files.md#moving-files) for safe storage practices.
