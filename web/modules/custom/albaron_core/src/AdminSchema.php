<?php

namespace Drupal\albaron_core;

/**
 * Field definitions for the custom Al-Baron admin forms.
 *
 * Each type maps to an entity bundle; each field describes how it is edited:
 * - type: text | textarea | richtext | number | select | checkboxes | toggle
 *         | image | images | media_images | node_refs
 * - tr: translatable (one input per language, shown side by side).
 */
class AdminSchema {

  public const LANGS = ['ar', 'en'];

  /**
   * All manageable types.
   */
  public static function types(): array {
    $title = ['key' => 'title', 'field' => 'title', 'type' => 'text', 'tr' => TRUE, 'required' => TRUE, 'label' => ['ar' => 'الاسم', 'en' => 'Name'], 'section' => 'main'];
    $order = ['key' => 'order', 'field' => 'field_catalog_order', 'type' => 'number', 'label' => ['ar' => 'الترتيب', 'en' => 'Order'], 'help' => ['ar' => 'الأرقام الأصغر تظهر أولاً.', 'en' => 'Lower numbers appear first.'], 'section' => 'display'];
    $status = ['key' => 'status', 'field' => 'status', 'type' => 'toggle', 'label' => ['ar' => 'منشور على الموقع', 'en' => 'Published on the website'], 'section' => 'display', 'default' => TRUE];
    $body = ['key' => 'body', 'field' => 'body', 'type' => 'richtext', 'tr' => TRUE, 'label' => ['ar' => 'النص الكامل', 'en' => 'Full text'], 'help' => ['ar' => 'اترك سطراً فارغاً بين الفقرات.', 'en' => 'Leave an empty line between paragraphs.'], 'section' => 'main'];
    $summary = ['key' => 'summary', 'field' => 'field_summary', 'type' => 'textarea', 'tr' => TRUE, 'label' => ['ar' => 'ملخص قصير', 'en' => 'Short summary'], 'section' => 'main'];

    return [
      'product' => [
        'entity' => 'node',
        'bundle' => 'product',
        'label' => ['ar' => 'منتج', 'en' => 'Product'],
        'plural' => ['ar' => 'المنتجات', 'en' => 'Products'],
        'icon' => 'stone',
        'thumb' => 'stone_image',
        'sections' => [
          'main' => ['ar' => 'المعلومات الأساسية', 'en' => 'Basic information'],
          'images' => ['ar' => 'الصور', 'en' => 'Images'],
          'use' => ['ar' => 'الاستخدام والتشطيبات', 'en' => 'Use & finishes'],
          'specs' => ['ar' => 'المواصفات الفنية', 'en' => 'Technical specifications'],
          'display' => ['ar' => 'العرض', 'en' => 'Display'],
        ],
        'fields' => [
          $title,
          ['key' => 'origin', 'field' => 'field_origin', 'type' => 'select', 'required' => TRUE, 'label' => ['ar' => 'القسم', 'en' => 'Section'], 'section' => 'main', 'default' => 'quarry',
            'options' => ['quarry' => ['ar' => 'منتجات محاجرنا', 'en' => 'Our Quarry Products'], 'imported' => ['ar' => 'المنتجات المستوردة', 'en' => 'Imported Products']]],
          ['key' => 'summary', 'field' => 'field_summary', 'type' => 'textarea', 'tr' => TRUE, 'label' => ['ar' => 'الوصف', 'en' => 'Description'], 'help' => ['ar' => 'للمنتجات المستوردة: يظهر بجانب المواصفات.', 'en' => 'Imported products: shown next to the specifications.'], 'section' => 'main'],
          ['key' => 'stone_image', 'field' => 'field_stone_image', 'type' => 'image', 'dir' => 'products', 'label' => ['ar' => 'صورة الحجر', 'en' => 'Stone image'], 'help' => ['ar' => 'تظهر أعلى صفحة المنتج وعلى بطاقته.', 'en' => 'Shown at the top of the product page and on its card.'], 'section' => 'images'],
          ['key' => 'project_image', 'field' => 'field_project_image', 'type' => 'image', 'dir' => 'products', 'label' => ['ar' => 'صورة المشروع المرجعي', 'en' => 'Project reference image'], 'help' => ['ar' => 'لمنتجات المحاجر فقط.', 'en' => 'Quarry products only.'], 'section' => 'images'],
          ['key' => 'uses', 'field' => 'field_uses', 'type' => 'checkboxes', 'label' => ['ar' => 'مجالات الاستخدام', 'en' => 'Where it works'], 'section' => 'use',
            'options' => ['floors' => ['ar' => 'الأرضيات', 'en' => 'Floors'], 'wall_cladding' => ['ar' => 'تلبيس الجدران', 'en' => 'Wall cladding'], 'stairs' => ['ar' => 'الدرج', 'en' => 'Stairs'], 'kitchen_top' => ['ar' => 'أسطح المطبخ', 'en' => 'Kitchen top']]],
          ['key' => 'finishes', 'field' => 'field_finish_options', 'type' => 'checkboxes', 'label' => ['ar' => 'التشطيبات', 'en' => 'Finishes'], 'section' => 'use',
            'options' => ['bush_hammered' => ['ar' => 'مطبّة', 'en' => 'Bush Hammered'], 'polished' => ['ar' => 'مصقول', 'en' => 'Polished'], 'tobbzeh' => ['ar' => 'طبزة', 'en' => 'Tobbzeh']]],
          ['key' => 'cut', 'field' => 'field_cut_to_size', 'type' => 'toggle', 'label' => ['ar' => 'قصّ حسب المقاس', 'en' => 'Cut to size'], 'section' => 'use'],
          ['key' => 'spec_water', 'field' => 'field_spec_water', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'امتصاص الماء (%)', 'en' => 'Water absorption (%)'], 'section' => 'specs'],
          ['key' => 'spec_gravity', 'field' => 'field_spec_gravity', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'الكثافة النوعية', 'en' => 'Specific gravity'], 'section' => 'specs'],
          ['key' => 'spec_dry', 'field' => 'field_spec_comp_dry', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'مقاومة الضغط - جاف (MPa)', 'en' => 'Compressive strength, dry (MPa)'], 'section' => 'specs'],
          ['key' => 'spec_wet', 'field' => 'field_spec_comp_wet', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'مقاومة الضغط - رطب (MPa)', 'en' => 'Compressive strength, wet (MPa)'], 'section' => 'specs'],
          ['key' => 'spec_flex', 'field' => 'field_spec_flexural', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'مقاومة الانحناء (MPa)', 'en' => 'Flexural strength (MPa)'], 'section' => 'specs'],
          ['key' => 'spec_groove', 'field' => 'field_spec_groove', 'type' => 'text', 'ltr' => TRUE, 'label' => ['ar' => 'طول أخدود التآكل (mm)', 'en' => 'Groove length (mm)'], 'section' => 'specs'],
          ['key' => 'featured', 'field' => 'field_featured', 'type' => 'toggle', 'label' => ['ar' => 'مميّز في الصفحة الرئيسية', 'en' => 'Featured on the home page'], 'section' => 'display'],
          $order,
          $status,
        ],
      ],
      'cladding' => [
        'entity' => 'node',
        'bundle' => 'cladding',
        'label' => ['ar' => 'نمط كسوة', 'en' => 'Cladding style'],
        'plural' => ['ar' => 'أنماط الكسوة', 'en' => 'Cladding styles'],
        'icon' => 'wall',
        'thumb' => 'photos',
        'sections' => ['main' => ['ar' => 'المعلومات', 'en' => 'Details'], 'images' => ['ar' => 'الصور', 'en' => 'Photos'], 'display' => ['ar' => 'العرض', 'en' => 'Display']],
        'fields' => [
          $title,
          ['key' => 'photos', 'field' => 'field_photos', 'type' => 'images', 'dir' => 'cladding', 'label' => ['ar' => 'الصور', 'en' => 'Photos'], 'help' => ['ar' => 'الصورة الأولى تظهر بحجم كبير. اسحب لإعادة الترتيب.', 'en' => 'The first photo is shown large. Drag to reorder.'], 'section' => 'images'],
          $order,
          $status,
        ],
      ],
      'finish' => [
        'entity' => 'taxonomy_term',
        'bundle' => 'finish',
        'label' => ['ar' => 'تشطيب', 'en' => 'Finish'],
        'plural' => ['ar' => 'التشطيبات', 'en' => 'Finishes'],
        'icon' => 'swatch',
        'thumb' => 'swatch',
        'sections' => ['main' => ['ar' => 'المعلومات', 'en' => 'Details'], 'images' => ['ar' => 'الصورة', 'en' => 'Image'], 'display' => ['ar' => 'العرض', 'en' => 'Display']],
        'fields' => [
          ['key' => 'title', 'field' => 'name', 'type' => 'text', 'tr' => TRUE, 'required' => TRUE, 'label' => ['ar' => 'الاسم', 'en' => 'Name'], 'section' => 'main'],
          ['key' => 'swatch', 'field' => 'field_swatch', 'type' => 'image', 'dir' => 'finishes', 'label' => ['ar' => 'صورة العيّنة', 'en' => 'Swatch image'], 'section' => 'images'],
          ['key' => 'order', 'field' => 'weight', 'type' => 'number', 'label' => ['ar' => 'الترتيب', 'en' => 'Order'], 'help' => ['ar' => 'الأرقام الأصغر تظهر أولاً.', 'en' => 'Lower numbers appear first.'], 'section' => 'display'],
          $status,
        ],
      ],
      'news' => [
        'entity' => 'node',
        'bundle' => 'news',
        'label' => ['ar' => 'خبر', 'en' => 'News article'],
        'plural' => ['ar' => 'الأخبار', 'en' => 'News'],
        'icon' => 'news',
        'thumb' => 'images',
        'sections' => ['main' => ['ar' => 'المحتوى', 'en' => 'Content'], 'images' => ['ar' => 'الصور', 'en' => 'Images'], 'display' => ['ar' => 'العرض', 'en' => 'Display']],
        'fields' => [
          ['key' => 'title', 'field' => 'title', 'type' => 'text', 'tr' => TRUE, 'required' => TRUE, 'label' => ['ar' => 'العنوان', 'en' => 'Title'], 'section' => 'main'],
          $summary,
          $body,
          ['key' => 'images', 'field' => 'field_images', 'type' => 'media_images', 'dir' => 'news', 'label' => ['ar' => 'الصور', 'en' => 'Images'], 'help' => ['ar' => 'الصورة الأولى هي صورة الغلاف.', 'en' => 'The first image is the cover.'], 'section' => 'images'],
          $status,
        ],
      ],
      'project' => [
        'entity' => 'node',
        'bundle' => 'project',
        'label' => ['ar' => 'مشروع', 'en' => 'Project'],
        'plural' => ['ar' => 'المشاريع', 'en' => 'Projects'],
        'icon' => 'building',
        'thumb' => 'images',
        // Shown as an unnamed photo gallery: the title is internal only.
        'auto_title' => ['ar' => 'مشروع', 'en' => 'Project'],
        'sections' => ['images' => ['ar' => 'الصور', 'en' => 'Photos'], 'display' => ['ar' => 'العرض', 'en' => 'Display']],
        'fields' => [
          ['key' => 'images', 'field' => 'field_images', 'type' => 'media_images', 'dir' => 'projects', 'required' => TRUE, 'label' => ['ar' => 'صور المشروع', 'en' => 'Project photos'], 'help' => ['ar' => 'تظهر في معرض صور المشاريع (بدون أسماء).', 'en' => 'Shown in the projects photo gallery (no names).'], 'section' => 'images'],
          $status,
        ],
      ],
      'exhibition' => [
        'entity' => 'node',
        'bundle' => 'exhibition',
        'label' => ['ar' => 'معرض', 'en' => 'Exhibition'],
        'plural' => ['ar' => 'المعارض', 'en' => 'Exhibitions'],
        'icon' => 'globe',
        'thumb' => 'photos',
        'sections' => ['main' => ['ar' => 'المعلومات', 'en' => 'Details'], 'images' => ['ar' => 'صور الجناح', 'en' => 'Stand photos'], 'display' => ['ar' => 'العرض', 'en' => 'Display']],
        'fields' => [
          ['key' => 'title', 'field' => 'title', 'type' => 'text', 'tr' => TRUE, 'required' => TRUE, 'label' => ['ar' => 'اسم المعرض', 'en' => 'Exhibition name'], 'section' => 'main'],
          ['key' => 'location', 'field' => 'field_location', 'type' => 'text', 'tr' => TRUE, 'label' => ['ar' => 'المدينة والدولة', 'en' => 'City and country'], 'section' => 'main'],
          ['key' => 'photos', 'field' => 'field_photos', 'type' => 'images', 'dir' => 'exhibitions', 'label' => ['ar' => 'الصور', 'en' => 'Photos'], 'help' => ['ar' => 'اختيارية، تظهر في معرض صور صفحة من نحن.', 'en' => 'Optional; shown in the About Us gallery.'], 'section' => 'images'],
          $order,
          $status,
        ],
      ],
    ];
  }

  /**
   * One type definition, or NULL.
   */
  public static function type(string $type): ?array {
    return self::types()[$type] ?? NULL;
  }

}
