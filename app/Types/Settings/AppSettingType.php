<?php

namespace App\Types\Settings;

use App\Interfaces\SettingInterface;
use App\Traits\SettingTrait;

class AppSettingType implements SettingInterface
{
    use SettingTrait;
    public string $customerAppstoreLink = '';
    public string $customerPlaystoreLink = '';
    public string $customerAppScheme = '';
    public string $customerAndroidMapKey = '';
    public string $customerIosMapKey = '';
    public string $sellerAppstoreLink = '';
    public string $sellerPlaystoreLink = '';
    public string $sellerAppScheme = '';
    public string $sellerAndroidMapKey = '';
    public string $sellerIosMapKey = '';
    public string $riderAppstoreLink = '';
    public string $riderPlaystoreLink = '';
    protected static function getValidationRules(): array
    {
        return [
            'customerAppstoreLink' => 'nullable|url',
            'customerPlaystoreLink' => 'nullable|url',
            'customerAppScheme' => ['nullable', 'regex:/^\S+$/'],
            'customerAndroidMapKey' => 'nullable|string|max:255',
            'customerIosMapKey' => 'nullable|string|max:255',
            'sellerAppstoreLink' => 'nullable|url',
            'sellerPlaystoreLink' => 'nullable|url',
            'sellerAppScheme' => ['nullable', 'regex:/^\S+$/'],
            'sellerAndroidMapKey' => 'nullable|string|max:255',
            'sellerIosMapKey' => 'nullable|string|max:255',
            'riderAppstoreLink' => 'nullable|url',
            'riderPlaystoreLink' => 'nullable|url',
        ];
    }
}
