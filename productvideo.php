<?php
if (!defined('_PS_VERSION_')) { exit; }

use Symfony\Component\Form\Extension\Core\Type\TextType;

class ProductVideo extends Module
{
    public function __construct()
    {
        $this->name = 'productvideo';
        $this->tab = 'front_office_features';
        $this->version = '1.3.3';
        $this->author = 'Muhammad Junayed';
        $this->need_instance = 0;

        parent::__construct();
        $this->displayName = $this->l('Product Video');
        $this->description = $this->l('Adds a product-specific video near the gallery (PS 8.1+).');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        return parent::install()
            && $this->installDb()
            // show before gallery; keep "after" as fallback for themes not calling the "before" hook
            && $this->registerHook('displayBeforeProductThumbs')
            && $this->registerHook('displayAfterProductThumbs')
            // product form hooks
            && $this->registerHook('actionProductFormDataProvider')
            && $this->registerHook('actionProductFormBuilderModifier')
            && $this->registerHook('actionAfterCreateProductFormHandler')
            && $this->registerHook('actionAfterUpdateProductFormHandler')
            // legacy safety net
            && $this->registerHook('actionProductSave');
    }

    private function installDb()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'productvideo` (
            `id_product` INT UNSIGNED NOT NULL PRIMARY KEY,
            `video_url` VARCHAR(255) NULL
        ) ENGINE='._MYSQL_ENGINE_.' DEFAULT CHARSET=utf8mb4;';
        return Db::getInstance()->execute($sql);
    }

    /* ===== Back Office: form data & field (ROOT-LEVEL field like your working code) ===== */

    public function hookActionProductFormDataProvider(array $params)
    {
        $idProduct = (int)($params['id'] ?? 0);
        return [
            'productvideo_url' => $idProduct ? $this->getVideoUrl($idProduct) : '',
        ];
    }

    public function hookActionProductFormBuilderModifier(array $params)
    {
        $formBuilder = $params['form_builder'];

        // Root-level field (matches your original working setup)
        $formBuilder->add('productvideo_url', TextType::class, [
            'label' => $this->l('Video URL'),
            'required' => false,
            'attr' => ['placeholder' => 'https://youtu.be/... | https://vimeo.com/... | https://.../file.mp4'],
            'data' => $params['data']['productvideo_url'] ?? '',
        ]);

        // Make sure it shows in the Options tab UI
        if (!isset($params['data']['tabs']['options'])) {
            $params['data']['tabs']['options'] = ['fields' => []];
        }
        $params['data']['tabs']['options']['fields'][] = 'productvideo_url';
    }

    public function hookActionAfterCreateProductFormHandler(array $params) { $this->persistFromForm($params); }
    public function hookActionAfterUpdateProductFormHandler(array $params) { $this->persistFromForm($params); }

    // Safety net for flows that bypass the new handlers
    public function hookActionProductSave($params)
    {
        $idProduct = (int)($params['id_product'] ?? 0);
        if (!$idProduct) return;

        // Read from legacy and Symfony-posted structures
        $val = Tools::getValue('productvideo_url');
        if ($val === null && isset($_POST['product']) && is_array($_POST['product'])) {
            $val = $_POST['product']['productvideo_url'] ?? null;
        }

        if ($val !== null) {
            $this->upsertVideoUrl($idProduct, trim((string)$val));
        }
    }

    private function persistFromForm(array $params): void
    {
        $idProduct = (int)($params['id'] ?? 0);
        if ($idProduct <= 0) return;

        $form = $params['form_data'] ?? [];
        $val = $form['productvideo_url'] ?? null;

        // extra guard (some themes wrap data under "product")
        if ($val === null && isset($_POST['product']) && is_array($_POST['product'])) {
            $val = $_POST['product']['productvideo_url'] ?? null;
        }

        if ($val !== null) {
            $this->upsertVideoUrl($idProduct, trim((string)$val));
        }
    }

    private function upsertVideoUrl(int $idProduct, string $videoUrl): void
    {
        $exists = (bool)Db::getInstance()->getValue(
            'SELECT id_product FROM '._DB_PREFIX_.'productvideo WHERE id_product='.(int)$idProduct
        );

        if ($exists) {
            Db::getInstance()->update('productvideo', ['video_url' => pSQL($videoUrl)], 'id_product='.(int)$idProduct);
        } else {
            Db::getInstance()->insert('productvideo', [
                'id_product' => $idProduct,
                'video_url'  => pSQL($videoUrl),
            ]);
        }
    }

    /* ===== Front Office: render near the gallery ===== */

    public function hookDisplayBeforeProductThumbs($params)
    {
        return $this->renderVideo($params);
    }
    public function hookDisplayAfterProductThumbs($params)
    {
        // Fallback if the Transformer theme does not call the "before" hook
        return $this->renderVideo($params);
    }

    private function renderVideo($params)
    {
        $product = $params['product'] ?? null;
        $idProduct = 0;

        if (is_array($product)) {
            $idProduct = (int)($product['id_product'] ?? $product['id'] ?? 0);
        } elseif ($product instanceof Product) {
            $idProduct = (int)$product->id;
        }
        if (!$idProduct) $idProduct = (int)Tools::getValue('id_product');
        if (!$idProduct) return '';

        $url = $this->getVideoUrl($idProduct);
        if (!$url) return '';

        $this->context->smarty->assign([
            'pv_embed' => $this->buildEmbedHtml($url),
        ]);

        return $this->fetch('module:'.$this->name.'/views/templates/hook/video.tpl');
    }

    private function getVideoUrl(int $idProduct): string
    {
        return (string)Db::getInstance()->getValue(
            'SELECT video_url FROM '._DB_PREFIX_.'productvideo WHERE id_product='.(int)$idProduct
        ) ?: '';
    }

    private function buildEmbedHtml(string $url): string
    {
        // YouTube
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_\-]{6,})#', $url, $m)) {
            $id = $m[1];
            $src = 'https://www.youtube.com/embed/'.pSQL($id)
                 .'?autoplay=1&mute=1&loop=1&playlist='.pSQL($id)
                 .'&controls=0&modestbranding=1&rel=0&playsinline=1';
            return '<iframe class="pv-iframe" src="'.$src.'" frameborder="0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe>';
        }

        // Vimeo
        if (preg_match('#vimeo\.com/(\d+)#', $url, $m)) {
            $id = $m[1];
            $src = 'https://player.vimeo.com/video/'.pSQL($id)
                 .'?autoplay=1&muted=1&loop=1&background=1&title=0&byline=0&portrait=0';
            return '<iframe class="pv-iframe" src="'.$src.'" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe>';
        }

        // MP4 (no controls, autoplay/muted/loop)
        if (preg_match('#\.mp4(\?.*)?$#i', $url)) {
            return '<video class="pv-video" autoplay muted loop playsinline preload="metadata">'
                 . '<source src="'.htmlspecialchars($url, ENT_QUOTES).'" type="video/mp4">'
                 . '</video>';
        }

        // Fallback
        return '<a href="'.htmlspecialchars($url, ENT_QUOTES).'" target="_blank" rel="noopener">'.$this->l('View product video').'</a>';
    }
}
