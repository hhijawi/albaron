<?php

/**
 * @file
 * Contact (inquiry) form: Arabic translation, inline thank-you message,
 * reply-to the visitor, and a real "from" address for notification emails.
 *
 * Run: vendor/bin/drush php:script scripts/setup_contact_form.php
 */

$config_factory = \Drupal::configFactory();

// Notification emails are sent "from" the site address; the default
// admin@example.com gets rejected or flagged as spam.
$config_factory->getEditable('system.site')->set('mail', 'info@albaron.ps')->save();

// Load without config overrides: the site default language is Arabic, and
// saving an overridden entity would write the Arabic strings into the base.
$webform = \Drupal::entityTypeManager()->getStorage('webform')->loadOverrideFree('inquiry');
if (!$webform) {
  print "Webform 'inquiry' not found.\n";
  return;
}

// Base (English) definition, restored on every run so the form is always complete.
$webform->set('title', 'Inquiry');
$webform->setElements([
  'row_name' => [
    '#type' => 'webform_flexbox',
    'name' => ['#type' => 'textfield', '#title' => 'Full name', '#required' => TRUE],
    'company' => ['#type' => 'textfield', '#title' => 'Company'],
  ],
  'row_contact' => [
    '#type' => 'webform_flexbox',
    'email' => ['#type' => 'email', '#title' => 'Email', '#required' => TRUE],
    'phone' => ['#type' => 'tel', '#title' => 'Phone / WhatsApp'],
  ],
  'country' => ['#type' => 'textfield', '#title' => 'Country', '#required' => TRUE],
  'row_product' => [
    '#type' => 'webform_flexbox',
    'product' => ['#type' => 'textfield', '#title' => 'Product of interest'],
    'finish' => ['#type' => 'textfield', '#title' => 'Preferred finish'],
  ],
  'quantity' => ['#type' => 'textfield', '#title' => 'Approximate quantity / project size'],
  'message' => ['#type' => 'textarea', '#title' => 'Your message', '#required' => TRUE],
  'consent' => ['#type' => 'checkbox', '#title' => 'I consent to Al-Baron contacting me about this inquiry. My details will be used only for this purpose.', '#required' => TRUE],
  'actions' => ['#type' => 'webform_actions', '#submit__label' => 'Send Inquiry'],
]);

// Show the thank-you message on the contact page instead of a bare page.
$webform->setSetting('confirmation_type', 'inline');
$webform->setSetting('confirmation_message', '<p><strong>Thank you, your inquiry has been sent.</strong></p><p>Our team will get back to you shortly, usually within one business day.</p>');
$webform->setSetting('confirmation_back', TRUE);
$webform->setSetting('confirmation_back_label', 'Send another inquiry');

// Replying to the notification email goes straight to the visitor.
$handler = $webform->getHandler('company_notification');
$config = $handler->getConfiguration();
$config['settings']['reply_to'] = '[webform_submission:values:email:raw]';
$config['settings']['from_name'] = 'Al-Baron Website';
$config['settings']['subject'] = 'New website inquiry from [webform_submission:values:name]';
$handler->setConfiguration($config);
$webform->save();
print "Webform settings updated.\n";

// Arabic translation (config override: only translatable properties).
// Keys are flat (webform translations ignore the flexbox row nesting).
$ar_elements = <<<'YAML'
name:
  '#title': 'الاسم الكامل'
company:
  '#title': 'الشركة'
email:
  '#title': 'البريد الإلكتروني'
phone:
  '#title': 'الهاتف / واتساب'
country:
  '#title': 'الدولة'
product:
  '#title': 'المنتج المطلوب'
finish:
  '#title': 'التشطيب المفضّل'
quantity:
  '#title': 'الكمية التقريبية / حجم المشروع'
message:
  '#title': 'رسالتك'
consent:
  '#title': 'أوافق على تواصل شركة البارون معي بخصوص هذا الاستفسار، وستُستخدم بياناتي لهذا الغرض فقط.'
actions:
  '#submit__label': 'إرسال الاستفسار'
YAML;

\Drupal::languageManager()->getLanguageConfigOverride('ar', 'webform.webform.inquiry')
  ->set('title', 'استفسار')
  ->set('elements', $ar_elements)
  ->set('settings.confirmation_message', '<p><strong>شكراً لك، تم إرسال استفسارك بنجاح.</strong></p><p>سيتواصل معك فريقنا قريباً، عادةً خلال يوم عمل واحد.</p>')
  ->set('settings.confirmation_back_label', 'إرسال استفسار آخر')
  ->save();
print "Arabic translation saved.\n";
