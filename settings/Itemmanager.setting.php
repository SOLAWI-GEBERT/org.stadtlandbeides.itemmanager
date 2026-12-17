<?php
/*
 * ------------------------------------------------------------+
 * | stadt, land, beides - CSA Support                                       |
 * | Copyright (C) 2021 Stadt, Land, Beides                               |
 * | Author: A. Gebert (webmaster -at- stadt-land-beides.de)  |
 * | https://stadt-land-beides.de/                                              |
 * +-------------------------------------------------------------+
 * | This program is released as free software under the          |
 * | Affero GPL license. You can redistribute it and/or               |
 * | modify it under the terms of this license which you            |
 * | can read by viewing the included agpl.txt or online             |
 * | at www.gnu.org/licenses/agpl.html. Removal of this            |
 * | copyright header is strictly prohibited without                    |
 * | written permission from the original author(s).                   |
 * +-------------------------------------------------------------
 */
use CRM_Itemmanager_ExtensionUtil as E;

return array(
    'itemmanager_keep_receive_date' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_keep_receive_date',
        'type' => 'Boolean',
        'add' => '5.0',
        'default' => '0',
        'quick_form_type' => 'YesNo',
        'html_type' => 'checkbox',
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Keep receive date after payment relation'),
        'title' => E::ts('Keep receive date of the contribution after processing the payment'),
        'help_text' => E::ts('Select Yes to keep the origin receive date untouched after a payment relation'),
    ),
    'itemmanager_filter_open_payments' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_filter_open_payments',
        'type' => 'Boolean',
        'add' => '5.0',
        'default' => '1',
        'quick_form_type' => 'YesNo',
        'html_type' => 'checkbox',
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Filter the SEPA relation for open payments only'),
        'title' => E::ts('Filter Open payments only'),
        'help_text' => E::ts('Select Yes to hide already paid contributions for payments'),
    ),
    'itemmanager_filter_past_payments' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_filter_past_payments',
        'type' => 'Boolean',
        'add' => '5.0',
        'default' => '1',
        'quick_form_type' => 'YesNo',
        'html_type' => 'checkbox',
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Filter the SEPA relation for past payments only'),
        'title' => E::ts('Filter Past payments only'),
        'help_text' => E::ts('Select Yes to hide future contributions for payments'),
    ),
    'itemmanager_show_hiden_periods' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_show_hiden_periods',
        'type' => 'Boolean',
        'add' => '5.0',
        'default' => '0',
        'quick_form_type' => 'YesNo',
        'html_type' => 'checkbox',
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Show again the hidden period settings'),
        'title' => E::ts('Shows the hidden periods in itemmanager settings'),
        'help_text' => E::ts('Select Yes to to make the hidden periods visible again'),
    ),
    'itemmanager_ai_api_key' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_ai_api_key',
        'type' => 'String',
        'add' => '5.0',
        'default' => '',
        'quick_form_type' => 'Element',
        'html_type' => 'password',
        'html_attributes' => array('size' => 50, 'autocomplete' => 'new-password'),
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('API key of the AI service (DeepSeek). Without a key the assistant is switched off. The saved key is not shown: leave the field empty to keep it, enter a single minus sign (-) to remove it.'),
        'title' => E::ts('AI assistant: API key'),
        'help_text' => E::ts('The key stays on the server and is only used to call the AI service.'),
    ),
    'itemmanager_ai_base_url' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_ai_base_url',
        'type' => 'String',
        'add' => '5.0',
        'default' => 'https://api.deepseek.com',
        'quick_form_type' => 'Element',
        'html_type' => 'text',
        'html_attributes' => array('size' => 50),
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Address of the AI service, without /chat/completions'),
        'title' => E::ts('AI assistant: address of the service'),
        'help_text' => E::ts('Any service with the chat completion interface of DeepSeek (OpenAI compatible) works.'),
    ),
    'itemmanager_ai_model' => array(
        'group_name' => 'Itemmanager Options',
        'group' => 'org.stadtlandbeides.itemmanager',
        'name' => 'itemmanager_ai_model',
        'type' => 'String',
        'add' => '5.0',
        'default' => 'deepseek-chat',
        'quick_form_type' => 'Element',
        'html_type' => 'text',
        'html_attributes' => array('size' => 30),
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Name of the model, for example deepseek-chat'),
        'title' => E::ts('AI assistant: model'),
        'help_text' => E::ts('The model must support tool calls.'),
    ),
    'line_item_number' => array(
        'name' => 'line_item_number',
        'type' => 'Integer',
        'default' => 10,
        'html_type' => 'text',
        'title' => E::ts('Maximum additional line items'),
        'is_domain' => 1,
        'is_contact' => 0,
        'description' => E::ts('Limits the number of lines shown'),
        'settings_pages' => ['contribute' => ['weight' => 10]],
        'on_change' => ['CRM_Itemmanager_Util_LineItemEditor::settingChange'],
    ),
);



