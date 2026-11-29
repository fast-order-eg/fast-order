<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StorefrontController extends Controller
{
    /**
     * Helper to adjust brightness of a hex color dynamically (for hover/light modes).
     */
    private function adjustBrightness($hex, $steps)
    {
        if (abs($steps) < 1) {
            $steps = $steps * 255;
        }
        $hex = ltrim($hex, '#');
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        $r = max(0, min(255, $r + $steps));
        $g = max(0, min(255, $g + $steps));
        $b = max(0, min(255, $b + $steps));

        $r_hex = str_pad(dechex(round($r)), 2, '0', STR_PAD_LEFT);
        $g_hex = str_pad(dechex(round($g)), 2, '0', STR_PAD_LEFT);
        $b_hex = str_pad(dechex(round($b)), 2, '0', STR_PAD_LEFT);

        return '#' . $r_hex . $g_hex . $b_hex;
    }

    private function getContrastColor($hex): string
    {
        $hex = ltrim($hex ?? '', '#');
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return '#ffffff';
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return ($yiq >= 150) ? '#111827' : '#ffffff';
    }

    /**
     * Serve a storefront page with injected pixels, SEO tags and dynamic theme settings.
     */
    public function servePage(Request $request, $page = 'index.html')
    {
        // Default to index.html if empty
        if (empty($page)) {
            $page = 'index.html';
        }

        // Add .html suffix if not present
        if (!Str::endsWith($page, '.html')) {
            $page .= '.html';
        }

        $themeService = app(\App\Services\ThemeService::class);
        $filePath = $themeService->resolveViewPath($page);

        if (!file_exists($filePath)) {
            $filePath = resource_path("views/shop/{$page}");
        }

        if (!file_exists($filePath)) {
            abort(404);
        }

        $html = file_get_contents($filePath);

        // Adjust HTML lang and dir dynamically based on store locale (default to Arabic RTL)
        $locale = $request->query('lang') ?? session('locale') ?? Setting::get('store_language', 'ar') ?: 'ar';
        if (!in_array($locale, ['ar', 'en'])) {
            $locale = 'ar';
        }
        $dir = ($locale === 'en') ? 'ltr' : 'rtl';
        $html = preg_replace('/<html[^>]*>/i', '<html lang="' . $locale . '" dir="' . $dir . '">', $html, 1);

        // Fetch settings for the current tenant
        $tenant = app()->bound(\App\Models\Tenant::class) ? app(\App\Models\Tenant::class) : null;
        $storeName = Setting::get('store_name') ?: ($tenant?->name ?? 'متجر إلكتروني');
        $storeLogo = Setting::getLogoUrl();
        $storeDescription = Setting::get('store_description') ?: ('تسوق أفضل المنتجات والعروض الحصرية بأعلى جودة وأفضل الأسعار من متجر ' . $storeName);
        $facebookPixelId = Setting::get('facebook_pixel_id', '');
        $tiktokPixelId = Setting::get('tiktok_pixel_id', '');
        $googleAnalyticsId = Setting::get('google_analytics_id', '');

        // Fetch settings for homepage sections and builder
        $storedCats = Setting::get('main_categories');
        $mainCategories = $storedCats
            ? (json_decode($storedCats, true) ?: Category::getMainCategories())
            : Category::getMainCategories();

        $homepageSections = Setting::get('homepage_sections');
        if ($homepageSections) {
            $homepageSections = json_decode($homepageSections, true);
        }
        if (!$homepageSections || !is_array($homepageSections)) {
            $homepageSections = [
                ['id' => 'hero_slider', 'enabled' => true, 'title' => 'البانر الإعلاني', 'title_en' => 'Hero Slider'],
                ['id' => 'featured_categories', 'enabled' => true, 'title' => 'الأقسام المميزة', 'title_en' => 'Featured Categories'],
                ['id' => 'best_offers', 'enabled' => true, 'title' => 'أفضل العروض والخصومات', 'title_en' => 'Best Offers & Discounts'],
                ['id' => 'best_sellers', 'enabled' => true, 'title' => 'الأكثر طلباً ومبيعاً', 'title_en' => 'Best Sellers'],
                ['id' => 'latest_products', 'enabled' => true, 'title' => 'أحدث المنتجات', 'title_en' => 'Latest Products']
            ];
        } else {
            // Ensure best_sellers is included if not present in custom saved sections
            $hasBestSellers = collect($homepageSections)->contains('id', 'best_sellers');
            if (!$hasBestSellers) {
                // insert best_sellers right before latest_products or at the end
                $homepageSections[] = ['id' => 'best_sellers', 'enabled' => true, 'title' => 'الأكثر طلباً ومبيعاً', 'title_en' => 'Best Sellers'];
            }
        }

        $featuredCats = Setting::get('homepage_featured_categories');
        $featuredCats = $featuredCats ? json_decode($featuredCats, true) : [];

        $bestOffersLimit = (int) Setting::get('homepage_best_offers_limit', 12);
        $bestSellersLimit = (int) Setting::get('homepage_best_sellers_limit', 12);
        $latestProductsLimit = (int) Setting::get('homepage_latest_products_limit', 12);

        $activeMenus = \App\Models\Menu::active()->get()->groupBy('location')->map(function ($items) {
            return $items->first()->items ?? [];
        })->toArray();

        $settingsData = [
            'phone' => Setting::get('phone', '01146520922'),
            'whatsapp' => Setting::get('whatsapp', '201146520922'),
            'facebook_page' => Setting::get('facebook_page', ''),
            'store_name' => $storeName,
            'store_logo_url' => Setting::getStoreLogoUrl(),
            'brand_logo_url' => Setting::getBrandLogoUrl(),
            'logo_url' => Setting::getLogoUrl(),
            'facebook_pixel_id' => $facebookPixelId,
            'tiktok_pixel_id' => $tiktokPixelId,
            'google_analytics_id' => $googleAnalyticsId,
            'main_categories' => $mainCategories,
            'homepage_sections' => $homepageSections,
            'homepage_featured_categories' => $featuredCats,
            'homepage_best_offers_limit' => $bestOffersLimit,
            'homepage_best_sellers_limit' => $bestSellersLimit,
            'homepage_latest_products_limit' => $latestProductsLimit,
            'menus' => $activeMenus,
        ];

        // Prepare head scripts to inject
        $headInjections = [
            '<script>window.__SITE_SETTINGS__ = ' . json_encode($settingsData, JSON_UNESCAPED_UNICODE) . ';</script>'
        ];
        $bodyInjections = [];

        // Live Chat Settings & Injections
        $liveChatProvider = Setting::get('live_chat_provider', 'none');
        $liveChatWhatsappNumber = Setting::get('live_chat_whatsapp_number', '');
        $liveChatTawktoPropertyId = Setting::get('live_chat_tawkto_property_id', '');
        $liveChatSettings = json_decode(Setting::get('live_chat_settings', '{}'), true);

        if ($liveChatProvider === 'tawkto' && !empty($liveChatTawktoPropertyId)) {
            $headInjections[] = '<!-- Tawk.to Live Chat Widget -->
<script type="text/javascript">
var Tawk_API=Tawk_API||{}, Tawk_LoadStart=new Date();
(function(){
var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];
s1.async=true;
s1.src=\'https://embed.tawk.to/' . e($liveChatTawktoPropertyId) . '/default\';
s1.charset=\'UTF-8\';
s1.setAttribute(\'crossorigin\',\'*\');
s0.parentNode.insertBefore(s1,s0);
})();
</script>
<!-- End Tawk.to Live Chat Widget -->';
        } elseif ($liveChatProvider === 'whatsapp' && !empty($liveChatWhatsappNumber)) {
            $bubbleColor = $liveChatSettings['bubble_color'] ?? '#25D366';
            $welcomeMsg = $liveChatSettings['welcome_message'] ?? 'مرحباً بك! كيف يمكنني مساعدتك؟';
            $prefilledText = rawurlencode($liveChatSettings['whatsapp_prefilled_text'] ?? 'أريد الاستفسار عن المنتجات');

            $whatsappWidgetHtml = '<!-- WhatsApp Floating Chat Widget -->
<div id="whatsapp-chat-widget" style="position: fixed; bottom: 24px; right: 24px; z-index: 99999; font-family: \'Cairo\', sans-serif; direction: rtl;">
  <!-- Bubble Button -->
  <button id="whatsapp-bubble" style="width: 60px; height: 60px; border-radius: 50%; background-color: ' . e($bubbleColor) . '; color: white; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.15); cursor: pointer; display: flex; align-items: center; justify-content: center; position: relative; transition: all 0.3s ease;">
    <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24" style="width: 32px; height: 32px;">
      <path d="M12.031 2c-5.516 0-9.985 4.469-9.985 9.985 0 2.22.723 4.27 1.947 5.929L2.5 21.5l3.743-1.423a9.92 9.92 0 005.788 1.875c5.516 0 9.985-4.469 9.985-9.985C22.016 6.469 17.547 2 12.031 2zm6.275 14.153c-.255.719-1.503 1.3-2.072 1.385-.568.087-1.129.176-3.649-.824-2.859-1.135-4.664-4.053-4.808-4.244-.142-.191-1.144-1.522-1.144-2.905 0-1.383.723-2.062.981-2.338.257-.276.568-.344.756-.344.188 0 .376.002.538.01.171.008.397-.065.62.484.228.56.779 1.9.847 2.038.067.138.113.298.02.484-.09.186-.138.302-.274.459-.138.158-.291.353-.415.474-.138.138-.282.289-.122.564.161.276.716 1.185 1.537 1.916.821.731 1.513.957 1.724 1.053.211.096.335.08.459-.063.124-.143.528-.615.67-.824.143-.207.286-.176.48-.104.195.073 1.233.582 1.444.688.211.106.353.158.405.249.053.092.053.53-.202 1.251z"/>
    </svg>
    <span style="position: absolute; top: -4px; right: -4px; width: 14px; height: 14px; background-color: #ef4444; border: 2px solid white; border-radius: 50%;"></span>
  </button>

  <!-- Popup Window -->
  <div id="whatsapp-popup" style="display: none; position: absolute; bottom: 80px; right: 0; width: 330px; background: white; border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,0.15); overflow: hidden; transition: all 0.3s ease; border: 1px solid #f0f0f0;">
    <!-- Header -->
    <div style="background-color: ' . e($bubbleColor) . '; padding: 20px; color: white; position: relative;">
      <button id="whatsapp-close" style="position: absolute; top: 12px; left: 12px; background: transparent; border: none; color: white; font-size: 20px; cursor: pointer; opacity: 0.8;">&times;</button>
      <div style="display: flex; align-items: center; gap: 12px;">
        <div style="width: 48px; height: 48px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; font-size: 24px; font-weight: bold;">
          💬
        </div>
        <div>
          <h4 style="margin: 0; font-size: 16px; font-weight: bold;">' . e($storeName) . '</h4>
          <p style="margin: 3px 0 0 0; font-size: 12px; opacity: 0.9; display: flex; align-items: center; gap: 4px;">
            <span style="width: 8px; height: 8px; background-color: #4ade80; border-radius: 50%; display: inline-block;"></span>
            متصل الآن (جاهز للمساعدة)
          </p>
        </div>
      </div>
    </div>
    <!-- Body -->
    <div style="padding: 20px; background-color: #f4f7f6; min-height: 80px;">
      <div style="background: white; padding: 12px 16px; border-radius: 12px; font-size: 14px; color: #4a4a4a; line-height: 1.5; box-shadow: 0 1px 2px rgba(0,0,0,0.05); position: relative;">
        ' . e($welcomeMsg) . '
        <span style="position: absolute; right: -6px; top: 12px; width: 0; height: 0; border-top: 6px solid transparent; border-bottom: 6px solid transparent; border-left: 6px solid white;"></span>
      </div>
    </div>
    <!-- Footer -->
    <div style="padding: 16px; background: white; text-align: center;">
      <a href="https://wa.me/' . e($liveChatWhatsappNumber) . '?text=' . $prefilledText . '" target="_blank" id="whatsapp-submit" style="display: block; background-color: ' . e($bubbleColor) . '; color: white; text-decoration: none; padding: 12px 24px; border-radius: 12px; font-weight: bold; font-size: 14px; box-shadow: 0 4px 10px rgba(37,211,102,0.3); transition: all 0.2s ease;">
        ابدأ المحادثة الآن
      </a>
    </div>
  </div>
</div>

<script>
  (function() {
    var bubble = document.getElementById("whatsapp-bubble");
    var popup = document.getElementById("whatsapp-popup");
    var closeBtn = document.getElementById("whatsapp-close");
    
    if (bubble && popup) {
      bubble.addEventListener("click", function() {
        if (popup.style.display === "none") {
          popup.style.display = "block";
        } else {
          popup.style.display = "none";
        }
      });
    }
    
    if (closeBtn && popup) {
      closeBtn.addEventListener("click", function(e) {
        e.stopPropagation();
        popup.style.display = "none";
      });
    }
  })();
</script>';

            $bodyInjections[] = $whatsappWidgetHtml;
        }

        // Fetch Theme Customization settings
        $themeCustomizationJson = Setting::get('theme_customization');
        $themeCustomization = $themeCustomizationJson ? json_decode($themeCustomizationJson, true) : [];

        $primaryColor = $themeCustomization['primary_color'] ?? Setting::get('primary_color', '#F97316');
        $secondaryColor = $themeCustomization['secondary_color'] ?? Setting::get('secondary_color', '#1F2937');
        $backgroundColor = $themeCustomization['background_color'] ?? Setting::get('background_color', '#FFFFFF');
        $fontFamily = $themeCustomization['font_family'] ?? Setting::get('font_family', 'Cairo');
        $favicon = Setting::get('favicon');
        $logo = Setting::get('logo');
        $headerLayout = $themeCustomization['header_layout'] ?? Setting::get('header_layout', 'Classic');
        $headerLayoutLower = strtolower($headerLayout);

        $bannerLayout = $themeCustomization['banner_layout'] ?? Setting::get('banner_layout', 'Slider');
        $bannerLayoutSlug = \Illuminate\Support\Str::slug($bannerLayout);

        $borderRadius = $themeCustomization['border_radius'] ?? Setting::get('border_radius', '8px');

        // Dynamically build font import link and stack
        $fontLinks = [
            'Cairo' => 'https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap',
            'Tajawal' => 'https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap',
            'Inter' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
            'Roboto' => 'https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap',
            'Almarai' => 'https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap',
        ];
        $fontStack = "'$fontFamily', system-ui, -apple-system, sans-serif";

        $primaryHover = $this->adjustBrightness($primaryColor, -0.08);
        $primaryLight = $this->adjustBrightness($primaryColor, 0.85);
        $secondaryHover = $this->adjustBrightness($secondaryColor, -0.08);
        $primaryContrast = $this->getContrastColor($primaryColor);

        // Inject dynamic styles (CSS variables) and font import
        $headInjections[] = '<!-- Dynamic Theme Customization (CSS Variables & Overrides) -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="' . ($fontLinks[$fontFamily] ?? $fontLinks['Cairo']) . '" rel="stylesheet">
<style>
  :root {
    --primary-color: ' . $primaryColor . ' !important;
    --primary-contrast: ' . $primaryContrast . ' !important;
    --primary-hover: ' . $primaryHover . ' !important;
    --primary-light: ' . $primaryLight . ' !important;
    --secondary-color: ' . $secondaryColor . ' !important;
    --secondary-hover: ' . $secondaryHover . ' !important;
    --font-family: ' . $fontStack . ' !important;
    --border-radius: ' . $borderRadius . ' !important;
  }
  html, body {
    font-family: var(--font-family) !important;
    direction: rtl;
    text-align: right;
  }
  html[dir="rtl"], html[dir="rtl"] body {
    direction: rtl !important;
    text-align: right !important;
  }
  html[dir="ltr"], html[dir="ltr"] body {
    direction: ltr !important;
    text-align: left !important;
  }

  /* Page Titles Alignment */
  .page-title, h1.page-title {
    text-align: right !important;
  }
  html[dir="ltr"] .page-title, html[dir="ltr"] h1.page-title {
    text-align: left !important;
  }

  /* Category Card Square & Clean Styling (Remove circular borders & distortion) */
  .category-card {
    border-radius: var(--border-radius) !important;
    padding: 0 !important;
    overflow: hidden !important;
    background: #ffffff !important;
    border: 1px solid #e5e7eb !important;
    text-align: center !important;
    display: flex !important;
    flex-direction: column !important;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04) !important;
  }
  .category-card img, #categoriesGrid .card img, .subcategories-grid .card img {
    width: 100% !important;
    aspect-ratio: 1 / 1 !important;
    height: auto !important;
    max-height: none !important;
    object-fit: cover !important;
    border-radius: 0 !important;
    margin: 0 !important;
    border: none !important;
    display: block !important;
  }
  .category-card .body {
    padding: 12px 10px !important;
    background: #ffffff !important;
    text-align: center !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
  }
  .category-card .title, .category-card h3 {
    margin: 0 !important;
    font-size: 1rem !important;
    font-weight: 700 !important;
    text-align: center !important;
    color: #1f2937 !important;
  }

  /* Mobile Menu Toggle Animation (Hamburger to X) */
  .menu-toggle {
    display: none;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: 4px;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 6px;
    width: 38px;
    height: 38px;
    cursor: pointer;
    position: relative;
    transition: all 0.25s ease;
  }
  .menu-toggle span {
    display: block;
    width: 20px;
    height: 2px;
    background: #111827;
    border-radius: 2px;
    transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    transform-origin: center;
  }
  .menu-toggle.open span:nth-child(1) {
    transform: translateY(6px) rotate(45deg) !important;
  }
  .menu-toggle.open span:nth-child(2) {
    opacity: 0 !important;
    transform: scale(0) !important;
  }
  .menu-toggle.open span:nth-child(3) {
    transform: translateY(-6px) rotate(-45deg) !important;
  }
  @media (max-width: 768px) {
    .menu-toggle {
      display: flex !important;
    }
  }

  /* Main Category Header Luxury Black Styling */
  .main-category-header {
    background: #0f172a !important;
    border-radius: var(--border-radius) !important;
    box-shadow: 0 4px 18px rgba(0,0,0,0.15) !important;
    text-align: center !important;
    margin-bottom: 1.5rem !important;
    overflow: hidden !important;
  }
  .main-category-header h2 {
    color: #ffffff !important;
    font-size: 1.35rem !important;
    margin: 0 !important;
    font-weight: 800 !important;
    padding: 0.85rem 1.25rem !important;
    text-shadow: none !important;
  }

  /* Slider Arrows & Dots */
  .slider-btn, .slider-btn.prev, .slider-btn.next {
    display: none !important;
  }
  .slider-dots {
    position: absolute;
    bottom: 16px;
    left: 50%;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    gap: 8px;
    z-index: 20;
    padding: 6px 14px;
    background: rgba(0, 0, 0, 0.35);
    backdrop-filter: blur(4px);
    border-radius: 999px;
  }
  .slider-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.45);
    border: none;
    cursor: pointer;
    transition: all 0.3s ease;
    padding: 0;
    display: block;
  }
  .slider-dot:hover {
    background: rgba(255, 255, 255, 0.8);
  }
  .slider-dot.active {
    background: #ffffff;
    width: 22px;
    border-radius: 6px;
  }
  @media (max-width: 768px) {
    .slider-dots {
      display: none !important;
    }
  }

  /* Horizontal Swipeable Product & Category Carousel */
  .product-slider-wrapper {
    position: relative;
    width: 100%;
    margin: 0 auto;
  }
  .product-slider-track,
  #homepageSections #offersGrid,
  #homepageSections #bestSellersGrid,
  #homepageSections #productsGrid,
  #homepageSections #homeProductsGrid,
  #relatedGrid,
  #crossSellGrid {
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    gap: 14px !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    scroll-snap-type: x mandatory;
    -webkit-overflow-scrolling: touch !important;
    padding: 6px 4px 14px 4px !important;
    scrollbar-width: none !important;
    -ms-overflow-style: none !important;
    scroll-behavior: smooth;
    cursor: grab;
  }
  .product-slider-track::-webkit-scrollbar,
  #homepageSections #offersGrid::-webkit-scrollbar,
  #homepageSections #bestSellersGrid::-webkit-scrollbar,
  #homepageSections #productsGrid::-webkit-scrollbar,
  #homepageSections #homeProductsGrid::-webkit-scrollbar,
  #relatedGrid::-webkit-scrollbar,
  #crossSellGrid::-webkit-scrollbar {
    display: none !important;
  }
  .product-slider-track.dragging {
    cursor: grabbing !important;
    scroll-snap-type: none !important;
    scroll-behavior: auto !important;
  }
  .product-slider-track .card,
  #homepageSections #offersGrid .card,
  #homepageSections #bestSellersGrid .card,
  #homepageSections #productsGrid .card,
  #homepageSections #homeProductsGrid .card,
  #relatedGrid .card,
  #crossSellGrid .card {
    flex: 0 0 230px !important;
    min-width: 230px !important;
    max-width: 230px !important;
    scroll-snap-align: start;
    height: 100%;
    box-sizing: border-box !important;
  }
  @media (min-width: 1024px) {
    .product-slider-track .card,
    #homepageSections #offersGrid .card,
    #homepageSections #bestSellersGrid .card,
    #homepageSections #productsGrid .card,
    #homepageSections #homeProductsGrid .card,
    #relatedGrid .card,
    #crossSellGrid .card {
      flex: 0 0 250px !important;
      min-width: 250px !important;
      max-width: 250px !important;
    }
  }
  @media (max-width: 768px) {
    .product-slider-track,
    #homepageSections #offersGrid,
    #homepageSections #bestSellersGrid,
    #homepageSections #productsGrid,
    #homepageSections #homeProductsGrid,
    #relatedGrid,
    #crossSellGrid {
      gap: 10px !important;
      padding: 4px 2px 10px 2px !important;
    }
    .product-slider-track .card,
    #homepageSections #offersGrid .card,
    #homepageSections #bestSellersGrid .card,
    #homepageSections #productsGrid .card,
    #homepageSections #homeProductsGrid .card,
    #relatedGrid .card,
    #crossSellGrid .card {
      flex: 0 0 calc(50% - 5px) !important;
      min-width: calc(50% - 5px) !important;
      max-width: calc(50% - 5px) !important;
    }
    .slider-arrow-btn {
      display: none !important;
    }
  }

  .slider-arrow-btn {
    position: absolute;
    top: 45%;
    transform: translateY(-50%);
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #0f172a;
    color: #ffffff;
    border: 1px solid #334155;
    box-shadow: 0 4px 14px rgba(0,0,0,0.2);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 10;
    transition: all 0.2s ease;
    opacity: 0.9;
  }
  .slider-arrow-btn:hover {
    opacity: 1;
    transform: translateY(-50%) scale(1.1);
    background: #000000;
  }
  .slider-arrow-btn.prev-arrow {
    right: -14px;
  }
  .slider-arrow-btn.next-arrow {
    left: -14px;
  }

  /* Global Border Radius Customization Across Storefront */
  .card, .category-card, .product-card-skeleton, .product-card,
  .hero-slider .slider-container, .hero-slider .slide,
  .price-range-filter, .toolbar input, .toolbar select, .filter-dropdown,
  .category-chip, .cat-chip, .filter-option, .pill,
  .main-category-header, .toolbar, .banner-box, .input-group,
  .search-box input, .cart-item, .order-summary, .checkout-card {
    border-radius: var(--border-radius) !important;
  }

  .btn-primary, .btn-add, .call-now, button.btn-primary, a.btn-primary,
  .add-to-cart-btn, .btn-add-to-cart, button[type="submit"].btn-primary,
  .card .btn-add, .filter-btn, .empty-state a, .p-btn-add, .p-btn-buy-now,
  .btn-buy-now, #layoutToggleBtn, .search-trigger, .form-control,
  input[type="text"], input[type="number"], select, .btn-quantity {
    border-radius: var(--border-radius) !important;
  }

  /* Buttons & Action Items */
  .btn-primary, .btn-add, .call-now, button.btn-primary, a.btn-primary,
  .bg-indigo-600, .bg-blue-600, .bg-indigo-500, .bg-blue-500,
  .add-to-cart-btn, .btn-add-to-cart, button[type="submit"].btn-primary,
  .card .btn-add, .filter-btn, .empty-state a {
    background-color: var(--primary-color) !important;
    border-color: var(--primary-color) !important;
    color: #ffffff !important;
  }
  .btn-primary:hover, .btn-add:hover, .call-now:hover, button.btn-primary:hover,
  a.btn-primary:hover, .card .btn-add:hover, .filter-btn:hover, .empty-state a:hover {
    background-color: var(--primary-hover) !important;
    border-color: var(--primary-hover) !important;
  }

  /* Active Category Chips & Filter Options */
  .category-chip.active,
  .category-chip.active:hover,
  .category-chip.active:focus,
  .category-chip.active:focus-visible,
  .category-chip.active:active,
  .filter-option.active,
  .filter-option.active:hover,
  .filter-option.active:focus,
  .filter-option.active:focus-visible,
  .filter-option.active:active,
  .pill.active,
  .pill.active:hover,
  .pill.active:focus,
  .cat-chip.active,
  .cat-chip.active:hover,
  .cat-chip.active:focus {
    background-color: var(--primary-color) !important;
    border-color: var(--primary-color) !important;
    color: var(--primary-contrast, #ffffff) !important;
    box-shadow: 0 4px 12px color-mix(in srgb, var(--primary-color) 25%, transparent) !important;
  }
  .category-chip:not(.active):hover,
  .category-chip:not(.active):focus,
  .filter-option:not(.active):hover,
  .filter-option:not(.active):focus,
  .pill:not(.active):hover,
  .cat-chip:not(.active):hover {
    border-color: var(--primary-color) !important;
    color: var(--primary-color) !important;
  }

  /* Price Range Sliders */
  .slider-input::-webkit-slider-thumb {
    background-color: var(--primary-color) !important;
    box-shadow: 0 2px 6px color-mix(in srgb, var(--primary-color) 35%, transparent) !important;
  }
  .slider-input::-moz-range-thumb {
    background-color: var(--primary-color) !important;
    box-shadow: 0 2px 6px color-mix(in srgb, var(--primary-color) 35%, transparent) !important;
  }
  .price-labels strong, .price-max {
    color: var(--primary-color) !important;
  }

  /* Hide gallery navigation arrows - swipe only */
  .p-arrow, .lightbox .p-arrow {
    display: none !important;
    visibility: hidden !important;
    opacity: 0 !important;
    pointer-events: none !important;
  }

  /* Discount & Shipping Badges on Product Card */
  .discount-badge, .badge-discount {
    position: absolute !important;
    top: 8px !important;
    left: 8px !important;
    right: auto !important;
    background: #dc2626 !important;
    color: #ffffff !important;
    padding: 4px 10px !important;
    border-radius: 9999px !important;
    font-size: 0.75rem !important;
    font-weight: 700 !important;
    line-height: 1.2 !important;
    z-index: 5 !important;
    box-shadow: 0 2px 8px rgba(220, 38, 38, 0.25) !important;
    white-space: nowrap !important;
    pointer-events: none !important;
    border: none !important;
  }

  .free-shipping-badge {
    position: absolute !important;
    top: 8px !important;
    right: 8px !important;
    left: auto !important;
    background: #16a34a !important;
    color: #ffffff !important;
    padding: 4px 10px !important;
    border-radius: 9999px !important;
    font-size: 0.75rem !important;
    font-weight: 700 !important;
    line-height: 1.2 !important;
    z-index: 5 !important;
    box-shadow: 0 2px 8px rgba(22, 163, 74, 0.25) !important;
    white-space: nowrap !important;
    pointer-events: none !important;
  }

  @media (max-width: 768px) {
    /* Single Badge on Mobile: Full, normal size */
    .discount-badge, .badge-discount {
      top: 6px !important;
      left: 6px !important;
      padding: 3px 8px !important;
      font-size: 0.70rem !important;
      font-weight: 700 !important;
      line-height: 1.2 !important;
      border-radius: 9999px !important;
      box-shadow: 0 2px 6px rgba(220, 38, 38, 0.2) !important;
    }
    .free-shipping-badge {
      top: 6px !important;
      right: 6px !important;
      padding: 3px 8px !important;
      font-size: 0.70rem !important;
      font-weight: 700 !important;
      line-height: 1.2 !important;
      border-radius: 9999px !important;
      box-shadow: 0 2px 6px rgba(22, 163, 74, 0.2) !important;
    }

    /* Dual Badges on Mobile (Discount + Free Shipping simultaneously): Compact size */
    .card.has-dual-badges .discount-badge,
    .card.has-dual-badges .badge-discount,
    .card.has-dual-badges .free-shipping-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .discount-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .free-shipping-badge {
      top: 5px !important;
      padding: 2px 5px !important;
      font-size: 0.58rem !important;
      font-weight: 700 !important;
      line-height: 1.1 !important;
      border-radius: 4px !important;
      max-width: 48% !important;
    }
    .card.has-dual-badges .discount-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .discount-badge {
      left: 5px !important;
    }
    .card.has-dual-badges .free-shipping-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .free-shipping-badge {
      right: 5px !important;
    }
  }

  @media (max-width: 380px) {
    .card.has-dual-badges .discount-badge,
    .card.has-dual-badges .badge-discount,
    .card.has-dual-badges .free-shipping-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .discount-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .free-shipping-badge {
      top: 4px !important;
      padding: 1.5px 4px !important;
      font-size: 0.52rem !important;
    }
    .card.has-dual-badges .discount-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .discount-badge {
      left: 4px !important;
    }
    .card.has-dual-badges .free-shipping-badge,
    .card:has(.discount-badge):has(.free-shipping-badge) .free-shipping-badge {
      right: 4px !important;
    }
  }

  /* Nav Links & Header Icons */
  .nav a.active, .nav a:hover {
    background: var(--primary-light) !important;
    color: var(--primary-color) !important;
  }
  .icon-round, .icon-round i, .icon-round svg, .icons a, .icons a i,
  #cartIcon, #cartIcon i, .search-trigger, .search-trigger i,
  .lang-switcher, .fa-search, .fa-shopping-cart {
    color: var(--primary-color) !important;
    border-color: color-mix(in srgb, var(--primary-color) 40%, #e5e7eb) !important;
  }
  .icon-round:hover, .icon-round:hover i, .icons a:hover, #cartIcon:hover, .search-trigger:hover {
    background-color: var(--primary-light) !important;
    color: var(--primary-hover) !important;
    border-color: var(--primary-color) !important;
  }

  /* Text & Border Overrides */
  .text-primary, .card .price, .more, .more:hover, a.more, .brand span {
    color: var(--primary-color) !important;
  }

  /* Prevent horizontal scroll / overflow on entire page */
  html, body {
    overflow-x: hidden !important;
    max-width: 100vw !important;
    width: 100% !important;
    box-sizing: border-box !important;
  }

  /* === HEADER GLOBAL & LAYOUTS === */
  header.header, header.header-layout-classic, header.header-layout-centered {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    width: 100% !important;
    max-width: 1160px !important;
    margin: 0 auto !important;
    padding: 10px 16px !important;
    box-sizing: border-box !important;
  }
  header.header .brand, header.header-layout-classic .brand {
    order: 1 !important;
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    min-width: 0 !important;
    flex: 0 1 auto !important;
    overflow: hidden !important;
  }
  header.header .brand img, header.header-layout-classic .brand img, header.header-layout-centered .brand img {
    width: 38px !important;
    height: 38px !important;
    min-width: 38px !important;
    max-width: 38px !important;
    border-radius: 8px !important;
    border: 1px solid #e5e7eb !important;
    object-fit: cover !important;
    flex-shrink: 0 !important;
  }
  header.header .brand span, header.header-layout-classic .brand span, header.header-layout-centered .brand span,
  .brand span, #siteName, .site-name {
    font-size: 1.1rem !important;
    font-weight: 800 !important;
    line-height: 1.2 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    min-width: 0 !important;
    display: block !important;
  }
  .brand.long-name span, .brand-long-name, .brand span.brand-long-name {
    font-size: 0.92rem !important;
    font-weight: 700 !important;
  }
  .brand.very-long-name span, .brand-very-long-name, .brand span.brand-very-long-name {
    font-size: 0.82rem !important;
    font-weight: 700 !important;
  }
  header.header .nav, header.header-layout-classic .nav {
    order: 2 !important;
    display: flex !important;
    gap: 8px !important;
    align-items: center !important;
    margin: 0 auto !important;
  }
  header.header .icons, header.header-layout-classic .icons {
    order: 3 !important;
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    flex-shrink: 0 !important;
  }

  /* === HEADER LAYOUT 2: CENTERED (BALANCED LOGO CENTER) === */
  @media (min-width: 769px) {
    header.header-layout-centered {
      display: flex !important;
      flex-direction: column !important;
      align-items: center !important;
      text-align: center !important;
      gap: 12px !important;
      padding-top: 14px !important;
      padding-bottom: 14px !important;
      position: relative !important;
      width: 100% !important;
      max-width: 1160px !important;
      margin: 0 auto !important;
    }
    header.header-layout-centered .brand {
      order: 1 !important;
      margin: 0 auto !important;
    }
    header.header-layout-centered .nav {
      order: 2 !important;
      justify-content: center !important;
      width: 100% !important;
      border-top: 1px solid #f1f5f9 !important;
      padding-top: 10px !important;
      margin: 0 !important;
    }
    header.header-layout-centered .icons {
      position: absolute !important;
      inset-inline-start: 24px !important;
      top: 18px !important;
      margin: 0 !important;
    }
  }

  /* === MOBILE HEADER RESPONSIVE OVERRIDES (MAX-WIDTH 768px) === */
  @media (max-width: 768px) {
    html, body {
      overflow-x: hidden !important;
      max-width: 100vw !important;
      width: 100% !important;
    }
    header.header, header.header-layout-classic, header.header-layout-centered {
      display: flex !important;
      flex-direction: row !important;
      align-items: center !important;
      justify-content: space-between !important;
      position: sticky !important;
      top: 0 !important;
      z-index: 50 !important;
      padding: 6px 8px !important;
      box-sizing: border-box !important;
      width: 100% !important;
      max-width: 100vw !important;
      gap: 6px !important;
    }
    header.header .brand, header.header-layout-classic .brand, header.header-layout-centered .brand {
      order: 1 !important;
      margin: 0 !important;
      display: flex !important;
      align-items: center !important;
      gap: 5px !important;
      min-width: 0 !important;
      flex: 1 1 auto !important;
      max-width: calc(100vw - 135px) !important;
      overflow: hidden !important;
    }
    header.header .brand img, header.header-layout-classic .brand img, header.header-layout-centered .brand img {
      width: 34px !important;
      height: 34px !important;
      min-width: 34px !important;
      max-width: 34px !important;
      border-radius: 6px !important;
      flex-shrink: 0 !important;
    }
    header.header .brand span, header.header-layout-classic .brand span, header.header-layout-centered .brand span,
    .brand span, #siteName, .site-name {
      font-size: 0.85rem !important;
      font-weight: 700 !important;
      white-space: nowrap !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
      line-height: 1.15 !important;
      display: block !important;
      min-width: 0 !important;
    }
    .brand.long-name span, .brand-long-name, .brand span.brand-long-name,
    header.header .brand.long-name span {
      font-size: 0.76rem !important;
      line-height: 1.1 !important;
    }
    .brand.very-long-name span, .brand-very-long-name, .brand span.brand-very-long-name,
    header.header .brand.very-long-name span {
      font-size: 0.70rem !important;
      line-height: 1.1 !important;
    }
    header.header .icons, header.header-layout-classic .icons, header.header-layout-centered .icons {
      order: 2 !important;
      margin-inline-start: auto !important;
      display: flex !important;
      align-items: center !important;
      gap: 4px !important;
      flex-shrink: 0 !important;
    }
    .icon-round {
      width: 34px !important;
      height: 34px !important;
      min-width: 34px !important;
      flex-shrink: 0 !important;
    }
    header.header .menu-toggle, header.header-layout-classic .menu-toggle, header.header-layout-centered .menu-toggle {
      order: 3 !important;
      display: flex !important;
      width: 34px !important;
      height: 34px !important;
      min-width: 34px !important;
      padding: 5px !important;
      flex-shrink: 0 !important;
    }
    header.header .nav, header.header-layout-classic .nav, header.header-layout-centered .nav {
      position: absolute !important;
      top: 100% !important;
      right: 0 !important;
      left: 0 !important;
      width: 100% !important;
      background: #ffffff !important;
      border-top: 1px solid #f1f5f9 !important;
      border-bottom: 1px solid #e5e7eb !important;
      flex-direction: column !important;
      padding: 12px 16px !important;
      gap: 8px !important;
      display: none !important;
      box-shadow: 0 10px 25px rgba(0,0,0,0.1) !important;
      z-index: 9999 !important;
      margin: 0 !important;
    }
    header.header .nav.open, header.header-layout-classic .nav.open, header.header-layout-centered .nav.open {
      display: flex !important;
    }
  }

  @media (max-width: 360px) {
    header.header, header.header-layout-classic, header.header-layout-centered {
      padding: 4px 6px !important;
      gap: 4px !important;
    }
    header.header .brand, header.header-layout-classic .brand, header.header-layout-centered .brand {
      gap: 4px !important;
      max-width: calc(100vw - 118px) !important;
    }
    header.header .brand img {
      width: 28px !important;
      height: 28px !important;
      min-width: 28px !important;
      max-width: 28px !important;
    }
    header.header .brand span, .brand span, #siteName, .site-name {
      font-size: 0.74rem !important;
    }
    .brand.long-name span, .brand-long-name, .brand span.brand-long-name {
      font-size: 0.68rem !important;
    }
    .icon-round {
      width: 30px !important;
      height: 30px !important;
      min-width: 30px !important;
    }
    header.header .menu-toggle, header.header-layout-classic .menu-toggle, header.header-layout-centered .menu-toggle {
      width: 30px !important;
      height: 30px !important;
      min-width: 30px !important;
    }
  }

  /* === HERO BANNER LAYOUT 1: SLIDER === */
  .hero-slider.banner-layout-slider .slider-container {
    position: relative;
  }

  /* === HERO BANNER LAYOUT 2: GRID === */
  .hero-slider.banner-layout-grid {
    background: transparent !important;
    padding: 0 !important;
  }
  .hero-slider.banner-layout-grid .slider-container {
    max-width: 1100px !important;
    margin: 0 auto !important;
    background: transparent !important;
    box-shadow: none !important;
    overflow: visible !important;
    border-radius: 0 !important;
  }
  .hero-slider.banner-layout-grid .slides {
    display: grid !important;
    grid-template-columns: 1fr 2fr !important;
    grid-template-rows: 1fr 1fr !important;
    gap: 8px !important;
    width: 100% !important;
    transform: none !important;
    direction: rtl !important;
    align-items: stretch !important;
  }
  .hero-slider.banner-layout-grid .slide {
    display: block !important;
    position: relative !important;
    opacity: 1 !important;
    border-radius: 12px !important;
    overflow: hidden !important;
    box-shadow: 0 4px 14px rgba(0,0,0,0.06) !important;
    height: 100% !important;
    margin: 0 !important;
  }
  .hero-slider.banner-layout-grid .slide img {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
    display: block !important;
  }
  
  /* Slide 1: Main Large Banner on RIGHT */
  .hero-slider.banner-layout-grid .slide:nth-child(1) {
    grid-column: 2 !important;
    grid-row: 1 / span 2 !important;
    min-height: 200px !important;
    aspect-ratio: 16/10 !important;
  }
  
  /* Slide 2: Top Small Side Banner on LEFT */
  .hero-slider.banner-layout-grid .slide:nth-child(2) {
    grid-column: 1 !important;
    grid-row: 1 !important;
    height: 100% !important;
  }
  
  /* Slide 3: Bottom Small Side Banner on LEFT */
  .hero-slider.banner-layout-grid .slide:nth-child(3) {
    grid-column: 1 !important;
    grid-row: 2 !important;
    height: 100% !important;
  }

  .hero-slider.banner-layout-grid .slider-btn,
  .hero-slider.banner-layout-grid .slider-dots {
    display: none !important;
  }

  /* Mobile responsiveness for Grid: Large Banner on Right, Small Banners on Left */
  @media (max-width: 768px) {
    .hero-slider.banner-layout-grid .slides {
      grid-template-columns: 1fr 1.8fr !important;
      grid-template-rows: 1fr 1fr !important;
      gap: 6px !important;
    }
    .hero-slider.banner-layout-grid .slide {
      border-radius: 8px !important;
    }
    .hero-slider.banner-layout-grid .slide:nth-child(1) {
      min-height: 140px !important;
      aspect-ratio: 4/3 !important;
    }
    .hero-slider.banner-layout-grid .slide:nth-child(2) {
      height: 100% !important;
    }
    .hero-slider.banner-layout-grid .slide:nth-child(3) {
      height: 100% !important;
    }
  }

  /* === HERO BANNER LAYOUT 3: SINGLE BANNER === */
  .hero-slider.banner-layout-single-banner {
    width: 100% !important;
    background: transparent !important;
    padding: 0 !important;
  }
  .hero-slider.banner-layout-single-banner .slider-container {
    max-width: 1100px !important;
    width: 100% !important;
    border-radius: 16px !important;
    box-shadow: 0 8px 30px rgba(0,0,0,0.08) !important;
    margin: 0 auto !important;
    overflow: hidden !important;
  }
  .hero-slider.banner-layout-single-banner .slides {
    display: block !important;
    transform: none !important;
    width: 100% !important;
  }
  .hero-slider.banner-layout-single-banner .slide {
    display: none !important;
  }
  .hero-slider.banner-layout-single-banner .slide:first-child {
    display: block !important;
    opacity: 1 !important;
    position: relative !important;
    width: 100% !important;
    height: 70vh !important;
    min-height: 500px !important;
    max-height: 700px !important;
  }
  .hero-slider.banner-layout-single-banner .slide:first-child img {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
    object-position: center !important;
    display: block !important;
  }
  .hero-slider.banner-layout-single-banner .slider-btn,
  .hero-slider.banner-layout-single-banner .slider-dots {
    display: none !important;
  }

  @media (max-width: 768px) {
    .hero-slider.banner-layout-single-banner .slider-container {
      border-radius: 12px !important;
    }
    .hero-slider.banner-layout-single-banner .slide:first-child {
      height: 65vh !important;
      min-height: 460px !important;
      max-height: 580px !important;
    }
  }
</style>';

        // Inject header layout class into <header> element
        $html = preg_replace('/<header\s+class="([^"]*header[^"]*)"/i', '<header class="$1 header-layout-' . $headerLayoutLower . '"', $html);

        // Inject banner layout class into <section class="hero-slider">
        $html = preg_replace('/class="hero-slider"/i', 'class="hero-slider banner-layout-' . $bannerLayoutSlug . '"', $html);

        // Inject Favicon dynamically
        $faviconUrl = $favicon ? asset('storage/' . $favicon) : '/favicon.ico';
        $faviconHtml = '<link rel="icon" type="image/x-icon" href="' . e($faviconUrl) . '">';
        
        // Inject CSRF Token dynamically
        $csrfToken = csrf_token();
        $csrfMetaHtml = '<meta name="csrf-token" content="' . $csrfToken . '">';
        if (preg_match('/<meta[^>]*name=["\']csrf-token["\'][^>]*>/i', $html)) {
            $html = preg_replace('/<meta[^>]*name=["\']csrf-token["\'][^>]*>/i', $csrfMetaHtml, $html);
        } else {
            $headInjections[] = $csrfMetaHtml;
        }
        $headInjections[] = '<script>window.__CSRF_TOKEN__ = ' . json_encode($csrfToken) . ';</script>';

        // Replace existing icon link if present, or add to headInjections
        if (preg_match('/<link[^>]*rel=["\'](shortcut )?icon["\'][^>]*>/i', $html)) {
            $html = preg_replace('/<link[^>]*rel=["\'](shortcut )?icon["\'][^>]*>/i', $faviconHtml, $html);
        } else {
            $headInjections[] = $faviconHtml;
        }

        // Dynamically replace store name & logo in body elements if they exist
        $words = array_values(array_filter(preg_split('/\s+/u', trim($storeName))));
        $wordCount = count($words);
        $charCount = mb_strlen($storeName);

        $longClass = '';
        $spanClass = '';
        if ($wordCount >= 4 || $charCount >= 20) {
            $longClass = ' very-long-name';
            $spanClass = 'brand-very-long-name';
        } elseif ($wordCount >= 3 || $charCount >= 12) {
            $longClass = ' long-name';
            $spanClass = 'brand-long-name';
        }

        if ($longClass) {
            $html = preg_replace('/(<a[^>]*class=["\'][^"\']*brand)([^"\']*["\'])/i', '$1' . $longClass . '$2', $html);
        }

        if (preg_match('/<span id="siteName"[^>]*>.*?<\/span>/i', $html)) {
            $html = preg_replace('/<span id="siteName"[^>]*>.*?<\/span>/i', '<span id="siteName"' . ($spanClass ? ' class="' . $spanClass . '"' : '') . '>' . e($storeName) . '</span>', $html);
        } else {
            $html = preg_replace('/(<a[^>]*class=["\'][^"\']*brand[^"\']*["\'][^>]*>[\s\S]*?<span[^>]*>)(.*?)(<\/span>)/i', '$1' . e($storeName) . '$3', $html);
        }

        $resolvedLogoUrl = Setting::getLogoUrl();
        if ($resolvedLogoUrl) {
            if (preg_match('/(<img id="siteLogo"[^>]*src=")[^"]*("[^>]*>)/i', $html)) {
                $html = preg_replace('/(<img id="siteLogo"[^>]*src=")[^"]*("[^>]*>)/i', '$1' . e($resolvedLogoUrl) . '$2', $html);
            } else {
                $html = preg_replace('/(<a[^>]*class=["\'][^"\']*brand[^"\']*["\'][^>]*>[\s\S]*?<img[^>]*src=")[^"]*("[^>]*>)/i', '$1' . e($resolvedLogoUrl) . '$2', $html);
            }
        }

        // Google Analytics
        if ($googleAnalyticsId) {
            $headInjections[] = '<!-- Google Analytics -->
<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($googleAnalyticsId) . '"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag(\'js\', new Date());
  gtag(\'config\', \'' . e($googleAnalyticsId) . '\');
</script>
<!-- End Google Analytics -->';
        }

        // Facebook Pixel
        if ($facebookPixelId) {
            $pixelIds = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $facebookPixelId)));
            if (!empty($pixelIds)) {
                $inits = '';
                $noscripts = '';
                foreach ($pixelIds as $pid) {
                    $escapedPid = e($pid);
                    $inits .= "  fbq('init', '{$escapedPid}');\n";
                    $noscripts .= '<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=' . $escapedPid . '&ev=PageView&noscript=1"/></noscript>';
                }
                $headInjections[] = '<!-- Facebook Pixel Code -->
<script>
  !function(f,b,e,v,n,t,s)
  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
  n.callMethod.apply(n,arguments):n.queue.push(arguments)};
  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';
  n.queue=[];t=b.createElement(e);t.async=!0;
  t.src=v;s=b.getElementsByTagName(e)[0];
  s.parentNode.insertBefore(t,s)}(window, document,\'script\',
  \'https://connect.facebook.net/en_US/fbevents.js\');
' . $inits . '  fbq(\'track\', \'PageView\');
</script>';
                $bodyInjections[] = $noscripts;
            }
        }

        // TikTok Pixel
        if ($tiktokPixelId) {
            $pixelIds = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $tiktokPixelId)));
            if (!empty($pixelIds)) {
                $loads = '';
                foreach ($pixelIds as $pid) {
                    $escapedPid = e($pid);
                    $loads .= "    ttq.load('{$escapedPid}');\n";
                }
                $headInjections[] = '<!-- TikTok Pixel Code -->
<script>
  !function (w, d, t) {
    w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};
' . $loads . '    ttq.page();
  }(window, document, \'ttq\');
</script>
<!-- End TikTok Pixel Code -->';
            }
        }

        // Clean existing static open graph, twitter, canonical & robots tags if any
        $html = preg_replace('/<meta\s+property=["\']og:[^"\']+["\'][^>]*>/i', '', $html);
        $html = preg_replace('/<meta\s+name=["\']twitter:[^"\']+["\'][^>]*>/i', '', $html);
        $html = preg_replace('/<link\s+rel=["\']canonical["\'][^>]*>/i', '', $html);
        $html = preg_replace('/<meta\s+name=["\']robots["\'][^>]*>/i', '', $html);

        $schemeHost = $request->getSchemeAndHttpHost();
        $cleanDescText = function (?string $text, string $fallback, int $limit = 160): string {
            $stripped = strip_tags((string) $text);
            $normalized = trim((string) preg_replace('/\s+/u', ' ', $stripped));
            return $normalized !== '' ? Str::limit($normalized, $limit) : $fallback;
        };

        $isPrivatePreview = $request->filled('preview_token') || $request->filled('token');
        $noIndexPages = ['cart.html', 'checkout.html', 'account.html', 'order-success.html', 'tracking.html', 'wishlist.html'];
        $robotsDirective = ($isPrivatePreview || in_array($page, $noIndexPages, true))
            ? 'noindex, nofollow'
            : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        $headInjections[] = '<meta name="robots" content="' . $robotsDirective . '" />';
        $headInjections[] = '<link rel="alternate" type="text/plain" title="LLMs.txt" href="' . e($schemeHost . '/llms.txt') . '" />';

        $ssrProductHtml = '';
        $ssrCatalogNoscriptHtml = '';

        // Handle Product Details Page specific SEO (JSON-LD, Canonical, OpenGraph & SSR Fallback)
        if ($page === 'product.html' && $request->has('id')) {
            $productId = (int) $request->query('id');
            $product = Product::with(['category', 'images'])->find($productId);

            if ($product) {
                $canonicalUrl = $schemeHost . '/shop/product.html?id=' . $product->id;
                $mainImageUrl = Product::resolveImageUrl($product->main_image_path ?: $product->image_url)
                    ?: ($storeLogo ?: 'https://dummyimage.com/600x400/e5e7eb/9ca3af.png&text=No+Image');

                $allImages = [$mainImageUrl];
                foreach ($product->images ?? [] as $gImg) {
                    $gUrl = Product::resolveImageUrl($gImg->image_path);
                    if ($gUrl && !in_array($gUrl, $allImages, true)) {
                        $allImages[] = $gUrl;
                    }
                }

                $description = $cleanDescText(
                    $product->description,
                    'اشتري ' . $product->name . ' بأفضل سعر وتوصيل سريع والدفع عند الاستلام من متجر ' . $storeName,
                    160
                );

                $price = (int) round((float) ($product->price_after ?? $product->price ?? 0));
                $priceBefore = (int) round((float) ($product->price_before ?? 0));
                $categoryName = $product->category?->name_ar ?: ($product->category?->name ?: null);
                $pageTitle = $product->name . ' - ' . $storeName;

                $productSchema = [
                    '@type' => 'Product',
                    '@id' => $canonicalUrl . '#product',
                    'name' => $product->name,
                    'image' => count($allImages) === 1 ? $allImages[0] : $allImages,
                    'description' => $description,
                    'sku' => 'PROD-' . $product->id,
                    'brand' => [
                        '@type' => 'Brand',
                        'name' => $storeName,
                    ],
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => $canonicalUrl,
                        'priceCurrency' => 'EGP',
                        'price' => $price,
                        'itemCondition' => 'https://schema.org/NewCondition',
                        'availability' => $product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                        'priceValidUntil' => now()->addYear()->format('Y-m-d'),
                        'seller' => [
                            '@type' => 'Organization',
                            'name' => $storeName,
                            'url' => $schemeHost,
                        ],
                    ],
                ];
                if ($categoryName) {
                    $productSchema['category'] = $categoryName;
                }

                $breadcrumbItems = [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => $storeName,
                        'item' => $schemeHost . '/',
                    ],
                ];
                if ($categoryName && $product->category_id) {
                    $breadcrumbItems[] = [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $categoryName,
                        'item' => $schemeHost . '/shop/category-products.html?category_id=' . $product->category_id,
                    ];
                }
                $breadcrumbItems[] = [
                    '@type' => 'ListItem',
                    'position' => count($breadcrumbItems) + 1,
                    'name' => $product->name,
                    'item' => $canonicalUrl,
                ];

                $jsonLd = [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        $productSchema,
                        [
                            '@type' => 'BreadcrumbList',
                            'itemListElement' => $breadcrumbItems,
                        ],
                    ],
                ];

                $headInjections[] = '<link rel="canonical" href="' . e($canonicalUrl) . '" />';
                $headInjections[] = '<!-- Structured Data (JSON-LD) -->
<script type="application/ld+json">
' . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . '
</script>';

                // Social Sharing & Open Graph Meta Tags (WhatsApp, Facebook, Twitter, Telegram)
                $headInjections[] = '<!-- Social Sharing & WhatsApp Preview Meta Tags -->
<meta property="og:type" content="product" />
<meta property="og:site_name" content="' . e($storeName) . '" />
<meta property="og:title" content="' . e($pageTitle) . '" />
<meta property="og:description" content="' . e($description) . '" />
<meta property="og:image" content="' . e($mainImageUrl) . '" />
<meta property="og:url" content="' . e($canonicalUrl) . '" />
<meta property="og:locale" content="ar_EG" />
<meta property="product:price:amount" content="' . e($price) . '" />
<meta property="product:price:currency" content="EGP" />
<meta property="product:availability" content="' . ($product->stock > 0 ? 'in stock' : 'out of stock') . '" />
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="' . e($pageTitle) . '" />
<meta name="twitter:description" content="' . e($description) . '" />
<meta name="twitter:image" content="' . e($mainImageUrl) . '" />';

                // Replace Page Title dynamically
                $titlePattern = '/<title>.*?<\/title>/i';
                $newTitle = '<title>' . e($pageTitle) . '</title>';
                if (preg_match($titlePattern, $html)) {
                    $html = preg_replace($titlePattern, $newTitle, $html);
                } else {
                    $headInjections[] = $newTitle;
                }

                // Add clean single-line Meta Description
                $html = preg_replace('/<meta\s+name=["\']description["\'][^>]*>/i', '', $html);
                $metaDesc = '<meta name="description" content="' . e($description) . '">';
                $html = str_ireplace('</head>', $metaDesc . "\n</head>", $html);

                // Build lightweight semantic SSR HTML inside #productRoot (instantly replaced by JS on browser load, directly readable by Googlebot & AI Crawlers)
                $colorNames = collect(is_array($product->colors) ? $product->colors : [])
                    ->map(fn($c) => is_array($c) ? ($c['name'] ?? '') : (string) $c)
                    ->filter()->values()->all();
                $sizeNames = collect(is_array($product->sizes) ? $product->sizes : [])
                    ->map(fn($s) => is_string($s) ? trim($s) : '')
                    ->filter()->values()->all();

                $relatedForSeo = Product::where('is_active', true)
                    ->where('id', '!=', $product->id)
                    ->when($product->category_id, fn($q) => $q->where('category_id', $product->category_id))
                    ->latest('id')
                    ->limit(6)
                    ->get(['id', 'name', 'price_after', 'price']);

                $ssrLines = [];
                $ssrLines[] = '<article class="seo-ssr-product" itemscope itemtype="https://schema.org/Product" style="padding:16px;background:#fff;border-radius:12px;">';
                $ssrLines[] = '  <h1 itemprop="name" style="margin:0 0 8px;">' . e($product->name) . '</h1>';
                if ($categoryName && $product->category_id) {
                    $ssrLines[] = '  <p><a href="/shop/category-products.html?category_id=' . (int) $product->category_id . '">' . e($categoryName) . '</a> - ' . e($storeName) . '</p>';
                }
                $ssrLines[] = '  <img itemprop="image" src="' . e($mainImageUrl) . '" alt="' . e($product->name) . '" style="max-width:360px;height:auto;border-radius:10px;" />';
                $priceText = number_format($price) . ' ج.م';
                if ($priceBefore > $price) {
                    $priceText .= ' (بدلاً من ' . number_format($priceBefore) . ' ج.م)';
                }
                $ssrLines[] = '  <p><strong>السعر:</strong> ' . e($priceText) . ' — ' . ($product->stock > 0 ? 'متوفر للطلب الآن والدفع عند الاستلام' : 'غير متوفر حالياً') . '</p>';
                if ($product->shipping_type === 'free') {
                    $ssrLines[] = '  <p>الشحن مجاني</p>';
                }
                if (!empty($colorNames)) {
                    $ssrLines[] = '  <p><strong>الألوان المتاحة:</strong> ' . e(implode('، ', $colorNames)) . '</p>';
                }
                if (!empty($sizeNames)) {
                    $ssrLines[] = '  <p><strong>المقاسات المتاحة:</strong> ' . e(implode('، ', $sizeNames)) . '</p>';
                }
                $ssrLines[] = '  <div itemprop="description">' . nl2br(e(trim(strip_tags((string) $product->description)) ?: $description)) . '</div>';
                if ($relatedForSeo->isNotEmpty()) {
                    $ssrLines[] = '  <nav aria-label="منتجات مشابهة"><h2>منتجات مشابهة في ' . e($storeName) . '</h2><ul>';
                    foreach ($relatedForSeo as $relP) {
                        $relPrice = (int) round((float) ($relP->price_after ?? $relP->price ?? 0));
                        $ssrLines[] = '    <li><a href="/shop/product.html?id=' . (int) $relP->id . '">' . e($relP->name) . ' - ' . number_format($relPrice) . ' ج.م</a></li>';
                    }
                    $ssrLines[] = '  </ul></nav>';
                }
                $ssrLines[] = '</article>';
                $ssrProductHtml = implode("\n", $ssrLines);
            }
        } else {
            // General store pages SEO (Home, Categories, Products, Category-Products)
            $cleanStoreDesc = $cleanDescText($storeDescription, 'تسوق أفضل المنتجات والعروض من متجر ' . $storeName, 160);
            $pageTitle = $storeName;
            $canonicalUrl = $schemeHost . '/';

            if ($page === 'categories.html') {
                $pageTitle = 'الأقسام - ' . $storeName;
                $canonicalUrl = $schemeHost . '/shop/categories.html';
            } elseif ($page === 'products.html') {
                $pageTitle = 'جميع المنتجات - ' . $storeName;
                $canonicalUrl = $schemeHost . '/shop/products.html';
            } elseif ($page === 'category-products.html') {
                $catId = (int) $request->query('category_id', 0);
                $catObj = $catId ? Category::find($catId) : null;
                $catLabel = $catObj ? ($catObj->name_ar ?: $catObj->name) : 'منتجات القسم';
                $pageTitle = $catLabel . ' - ' . $storeName;
                $canonicalUrl = $catId ? ($schemeHost . '/shop/category-products.html?category_id=' . $catId) : ($schemeHost . '/shop/categories.html');
            } elseif ($page === 'cart.html') {
                $pageTitle = 'سلة المشتريات - ' . $storeName;
                $canonicalUrl = $schemeHost . '/shop/cart.html';
            } elseif ($page === 'contact.html') {
                $pageTitle = 'تواصل معنا - ' . $storeName;
                $canonicalUrl = $schemeHost . '/shop/contact.html';
            }

            $storeSchema = [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Store',
                        '@id' => $schemeHost . '/#store',
                        'name' => $storeName,
                        'url' => $schemeHost . '/',
                        'description' => $cleanStoreDesc,
                        'image' => $storeLogo,
                        'logo' => $storeLogo,
                        'priceRange' => 'EGP',
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => $schemeHost . '/#website',
                        'name' => $storeName,
                        'url' => $schemeHost . '/',
                    ],
                ],
            ];

            $headInjections[] = '<link rel="canonical" href="' . e($canonicalUrl) . '" />';
            $headInjections[] = '<!-- Store Structured Data (JSON-LD) -->
<script type="application/ld+json">
' . json_encode($storeSchema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . '
</script>';

            // Social Sharing & Open Graph Meta Tags (WhatsApp, Facebook, Twitter, Telegram)
            $headInjections[] = '<!-- Social Sharing & WhatsApp Preview Meta Tags -->
<meta property="og:type" content="website" />
<meta property="og:site_name" content="' . e($storeName) . '" />
<meta property="og:title" content="' . e($pageTitle) . '" />
<meta property="og:description" content="' . e($cleanStoreDesc) . '" />
<meta property="og:image" content="' . e($storeLogo) . '" />
<meta property="og:url" content="' . e($canonicalUrl) . '" />
<meta property="og:locale" content="ar_EG" />
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="' . e($pageTitle) . '" />
<meta name="twitter:description" content="' . e($cleanStoreDesc) . '" />
<meta name="twitter:image" content="' . e($storeLogo) . '" />';

            $titlePattern = '/<title>.*?<\/title>/i';
            $newTitle = '<title>' . e($pageTitle) . '</title>';
            if (preg_match($titlePattern, $html)) {
                $html = preg_replace($titlePattern, $newTitle, $html);
            } else {
                $headInjections[] = $newTitle;
            }

            $html = preg_replace('/<meta\s+name=["\']description["\'][^>]*>/i', '', $html);
            $metaDesc = '<meta name="description" content="' . e($cleanStoreDesc) . '">';
            $html = str_ireplace('</head>', $metaDesc . "\n</head>", $html);

            // Crawl-friendly noscript catalog links on store index/products/categories pages
            if (in_array($page, ['index.html', 'products.html', 'categories.html', 'category-products.html'], true)) {
                $catLinks = Category::limit(30)->get(['id', 'name', 'name_ar']);
                $prodQuery = Product::where('is_active', true)->latest('id')->limit(60);
                if ($page === 'category-products.html' && $request->filled('category_id')) {
                    $prodQuery->where('category_id', (int) $request->query('category_id'));
                }
                $prodLinks = $prodQuery->get(['id', 'name', 'price_after', 'price']);

                $ns = ['<noscript><section style="padding:16px;">'];
                $ns[] = '<h1>' . e($pageTitle) . '</h1>';
                $ns[] = '<p>' . e($cleanStoreDesc) . '</p>';
                if ($catLinks->isNotEmpty()) {
                    $ns[] = '<h2>أقسام ' . e($storeName) . '</h2><ul>';
                    foreach ($catLinks as $cItem) {
                        $cTitle = $cItem->name_ar ?: $cItem->name;
                        $ns[] = '<li><a href="/shop/category-products.html?category_id=' . (int) $cItem->id . '">' . e($cTitle) . '</a></li>';
                    }
                    $ns[] = '</ul>';
                }
                if ($prodLinks->isNotEmpty()) {
                    $ns[] = '<h2>منتجات ' . e($storeName) . '</h2><ul>';
                    foreach ($prodLinks as $pItem) {
                        $pPrice = (int) round((float) ($pItem->price_after ?? $pItem->price ?? 0));
                        $ns[] = '<li><a href="/shop/product.html?id=' . (int) $pItem->id . '">' . e($pItem->name) . ' — ' . number_format($pPrice) . ' ج.م</a></li>';
                    }
                    $ns[] = '</ul>';
                }
                $ns[] = '</section></noscript>';
                $ssrCatalogNoscriptHtml = implode("\n", $ns);
            }
        }

        // Inject Mobile-optimized 2-line Product Titles (Amazon style)
        $headInjections[] = '<style id="fo-mobile-product-titles">
@media (max-width: 768px) {
  .card .title,
  .product-card .title,
  .product-title,
  .grid .card .title,
  .card .body h3.title,
  .card .body a h3,
  .card a h3,
  h3.title {
    font-size: 0.82rem !important;
    font-weight: 600 !important;
    line-height: 1.35 !important;
    min-height: 2.7em !important;
    max-height: 2.7em !important;
    height: 2.7em !important;
    display: -webkit-box !important;
    -webkit-line-clamp: 2 !important;
    line-clamp: 2 !important;
    -webkit-box-orient: vertical !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    text-align: center !important;
    margin: 0 0 6px 0 !important;
    padding: 0 2px !important;
    word-break: break-word !important;
    white-space: normal !important;
    letter-spacing: -0.2px !important;
  }
}
@media (max-width: 480px) {
  .card .title,
  .product-card .title,
  .product-title,
  .grid .card .title,
  .card .body h3.title,
  .card .body a h3,
  .card a h3,
  h3.title {
    font-size: 0.78rem !important;
    font-weight: 600 !important;
    line-height: 1.35 !important;
    min-height: 2.7em !important;
    max-height: 2.7em !important;
    height: 2.7em !important;
    display: -webkit-box !important;
    -webkit-line-clamp: 2 !important;
    line-clamp: 2 !important;
    -webkit-box-orient: vertical !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    text-align: center !important;
    margin: 0 0 4px 0 !important;
    padding: 0 2px !important;
    word-break: break-word !important;
    white-space: normal !important;
    letter-spacing: -0.2px !important;
  }
}
</style>';

        // Inject SSR product content directly inside #productRoot for instant Googlebot & AI crawler readability
        if ($ssrProductHtml !== '') {
            $html = preg_replace(
                '/(<div\s+id=["\']productRoot["\'][^>]*>)\s*(<\/div>)/i',
                '$1' . "\n" . $ssrProductHtml . "\n" . '$2',
                $html,
                1
            );
        }

        // Inject noscript catalog links before </main> on store index/products/categories pages
        if ($ssrCatalogNoscriptHtml !== '' && stripos($html, '</main>') !== false) {
            $html = str_ireplace('</main>', $ssrCatalogNoscriptHtml . "\n</main>", $html);
        }

        // Inject Head Scripts
        if (!empty($headInjections)) {
            $headContent = implode("\n", $headInjections);
            $html = str_ireplace('</head>', $headContent . "\n</head>", $html);
        }

        // Inject Body Scripts (e.g. facebook noscript)
        if (!empty($bodyInjections)) {
            $bodyContent = implode("\n", $bodyInjections);
            // Inject immediately after <body> tag
            if (preg_match('/<body[^>]*>/i', $html, $matches)) {
                $bodyTag = $matches[0];
                $html = str_ireplace($bodyTag, $bodyTag . "\n" . $bodyContent, $html);
            }
        }

        // Inject Realtime Abandoned Cart Auto-Capture Script before </body>
        $autoCaptureScript = <<<'HTML'
<!-- Fast Order Realtime Abandoned Cart Auto-Capture -->
<script>
(function() {
  if (window.__FO_AUTO_CAPTURE_INITIALIZED__) return;
  window.__FO_AUTO_CAPTURE_INITIALIZED__ = true;

  var lastSentSignature = '';
  var debounceTimer = null;

  function isProductPage() {
    return window.location.pathname.indexOf('product') !== -1 ||
           !!document.getElementById('productId') ||
           !!document.getElementById('quickCheckoutForm') ||
           !!document.getElementById('productQtyInput') ||
           /[?&]id=\d+/.test(window.location.search);
  }

  function extractProductPageSelections(qty) {
    var sizePieces = [];
    var colorPieces = [];
    var customOptions = {};

    var finalQty = parseInt(qty) || 1;

    for (var i = 0; i < finalQty; i++) {
      var sInp = document.querySelector('input[name="product_size_' + i + '"]:checked') ||
                 document.querySelector('input[name="product_size"]:checked') ||
                 document.querySelector('input[name="size"]:checked');
      if (sInp && sInp.value) {
        sizePieces.push(sInp.value);
      }

      var cInp = document.querySelector('input[name="product_color_' + i + '"]:checked') ||
                 document.querySelector('input[name="product_color"]:checked') ||
                 document.querySelector('input[name="color"]:checked');
      if (cInp && cInp.value) {
        colorPieces.push(cInp.value);
      }
    }

    var cvPiecesMap = {};
    var cvInputs = document.querySelectorAll('input[name^="product_cv_"]:checked');
    cvInputs.forEach(function(inp) {
      if (inp.value) {
        var cvName = inp.getAttribute('data-name');
        if (!cvName || cvName.startsWith('product_cv_')) {
          var cGroup = inp.closest('.cv-group-container');
          if (cGroup && cGroup.previousElementSibling) {
            cvName = (cGroup.previousElementSibling.textContent || '').replace(/[*:\s]+$/, '').trim();
          }
        }
        if (!cvName || cvName.startsWith('product_cv_')) {
          cvName = 'خيار إضافي';
        }
        var pieceIdx = inp.getAttribute('data-piece');
        if (pieceIdx === null || pieceIdx === undefined) {
          var parts = inp.name.split('_');
          pieceIdx = parts.length >= 4 ? parts[3] : '0';
        }
        if (!cvPiecesMap[cvName]) cvPiecesMap[cvName] = [];
        cvPiecesMap[cvName].push({ piece: parseInt(pieceIdx) || 0, val: inp.value });
      }
    });
    Object.keys(cvPiecesMap).forEach(function(cvName) {
      var pieces = cvPiecesMap[cvName];
      if (pieces.length > 1) {
        pieces.sort(function(a, b) { return a.piece - b.piece; });
        customOptions[cvName] = pieces.map(function(p) { return 'ق' + (p.piece + 1) + ': ' + p.val; }).join(' | ');
      } else if (pieces.length === 1) {
        customOptions[cvName] = pieces[0].val;
      }
    });

    if (sizePieces.length === 0) {
      var sizeSel = document.querySelector('select[name="size"], select[name="product_size"]');
      if (sizeSel && sizeSel.value) sizePieces.push(sizeSel.value);
    }
    if (colorPieces.length === 0) {
      var colorSel = document.querySelector('select[name="color"], select[name="product_color"]');
      if (colorSel && colorSel.value) colorPieces.push(colorSel.value);
    }

    var combinedSize = null;
    if (sizePieces.length > 0) {
      combinedSize = sizePieces.length > 1 
        ? sizePieces.map(function(s, idx) { return 'ق' + (idx + 1) + ': ' + s; }).join(' | ') 
        : sizePieces[0];
    }

    var combinedColor = null;
    if (colorPieces.length > 0) {
      combinedColor = colorPieces.length > 1 
        ? colorPieces.map(function(c, idx) { return 'ق' + (idx + 1) + ': ' + c; }).join(' | ') 
        : colorPieces[0];
    }

    return {
      selectedSize: combinedSize,
      selectedColor: combinedColor,
      options: Object.keys(customOptions).length > 0 ? customOptions : null,
      sizePieces: sizePieces,
      colorPieces: colorPieces
    };
  }
  window.extractProductPageSelections = extractProductPageSelections;

  function getCartItems() {
    var items = [];
    var onProdPage = isProductPage();

    if (onProdPage) {
      var prodId = document.getElementById('productId') ? document.getElementById('productId').value : null;
      if (!prodId) {
        var match = window.location.search.match(/[?&]id=(\d+)/);
        if (match) prodId = match[1];
      }
      var pData = window.currentProductData || null;

      var prodTitle = (pData && pData.name) || '';
      if (!prodTitle) {
        var prodTitleEl = document.querySelector('.p-info-card h1, .product-info h1, .p-title, h1.product-title, .product-name, h1');
        prodTitle = prodTitleEl ? prodTitleEl.innerText.trim() : 'منتج';
      }

      var prodPrice = 0;
      if (pData && (pData.price_after !== undefined || pData.price !== undefined)) {
        prodPrice = parseFloat(pData.price_after !== undefined ? pData.price_after : pData.price) || 0;
      }
      if (!prodPrice) {
        var prodPriceEl = document.querySelector('#mainPriceNow, .price-now, .p-current-price, .product-price, .price');
        if (prodPriceEl) {
          var cleanPrice = prodPriceEl.innerText.replace(/[^\d.]/g, '');
          prodPrice = parseFloat(cleanPrice) || 0;
        }
      }
      if (!prodPrice) {
        var buyBtn = document.querySelector('.p-btn-buy-now, .p-btn-add');
        if (buyBtn && buyBtn.dataset && buyBtn.dataset.price) {
          prodPrice = parseFloat(buyBtn.dataset.price) || 0;
        }
      }

      var prodImg = (pData && (pData.image_url || (pData.images && pData.images[0]))) || '';
      if (!prodImg) {
        var prodImgEl = document.querySelector('#pMain, .p-main img, .p-main-img img, .product-image img');
        prodImg = prodImgEl ? prodImgEl.src : '';
      }

      var qtyEl = document.getElementById('productQtyInput') || 
                  document.getElementById('productQty') || 
                  document.querySelector('input[name="quantity"]');
      var qty = qtyEl ? (parseInt(qtyEl.value) || 1) : 1;
      var variantInfo = extractProductPageSelections(qty);

      if (prodId) {
        items = [{
          id: prodId,
          product_id: prodId,
          name: prodTitle,
          price: prodPrice,
          qty: qty,
          quantity: qty,
          image: prodImg,
          selectedSize: variantInfo.selectedSize,
          selectedColor: variantInfo.selectedColor,
          options: variantInfo.options,
          sizePieces: variantInfo.sizePieces,
          colorPieces: variantInfo.colorPieces
        }];
        return items;
      }
    }

    try {
      if (window.BirdCart && typeof window.BirdCart.getItems === 'function') {
        items = window.BirdCart.getItems() || [];
      } else if (window.BirdCart && typeof window.BirdCart.getCart === 'function') {
        items = window.BirdCart.getCart() || [];
      } else {
        items = JSON.parse(localStorage.getItem('bird_cart') || '[]');
      }
    } catch(e) { items = []; }

    return items;
  }

  function captureAbandonedCart(isUnload) {
    if (window.__orderSubmitted) return;
    var phoneEl = document.getElementById('phoneInput') || 
                  document.querySelector('input[name="phone"]') || 
                  document.getElementById('quickPhone') || 
                  document.querySelector('input[type="tel"]');

    if (!phoneEl) return;

    var phoneVal = (phoneEl.value || '').trim().replace(/[\s\+\-]/g, '');
    if (phoneVal.startsWith('201')) phoneVal = '0' + phoneVal.substring(2);
    else if (phoneVal.startsWith('00201')) phoneVal = '0' + phoneVal.substring(4);

    if (!phoneVal || phoneVal.length < 8) return;

    var nameEl = document.getElementById('nameInput') || 
                 document.querySelector('input[name="name"]') || 
                 document.getElementById('quickName') || 
                 document.querySelector('input[name="customer_name"]');
    var nameVal = nameEl ? nameEl.value.trim() : '';

    var addrEl = document.getElementById('addressInput') || 
                 document.querySelector('input[name="address"], textarea[name="address"]') || 
                 document.getElementById('quickAddress') || 
                 document.querySelector('input[name="customer_address"]');
    var addrVal = addrEl ? addrEl.value.trim() : '';

    var govEl = document.getElementById('governorateSelect') || 
                document.getElementById('quickGovernorateSelect') || 
                document.querySelector('select[name="governorate_id"]');
    var govId = govEl ? govEl.value : '';
    var govName = (govEl && govEl.selectedIndex >= 0 && govEl.options[govEl.selectedIndex]) 
        ? govEl.options[govEl.selectedIndex].text.split('-')[0].trim() 
        : '';

    var items = getCartItems();
    var subtotal = items.reduce(function(acc, i) { 
      return acc + ((parseFloat(i.price) || 0) * (parseInt(i.qty || i.quantity) || 1)); 
    }, 0);

    var variantSig = (items[0] && ((items[0].selectedSize || '') + '|' + (items[0].selectedColor || ''))) || '';
    var currentSignature = phoneVal + '|' + nameVal + '|' + addrVal + '|' + govId + '|' + items.length + '|' + (items[0] ? (items[0].qty || 1) : 1) + '|' + variantSig + '|' + subtotal;
    if (currentSignature === lastSentSignature) return;

    var onProdPage = isProductPage();
    var source = onProdPage ? 'product_page' : 'checkout';

    var payload = {
      phone: phoneVal,
      customer_phone: phoneVal,
      name: nameVal,
      customer_name: nameVal,
      address: addrVal,
      customer_address: addrVal,
      governorate_id: govId,
      governorate: govName,
      items: items,
      subtotal: subtotal,
      total: subtotal,
      source: source
    };

    var csrf = (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').content : '') || window.__CSRF_TOKEN__ || '';

    try {
      fetch('/checkout/track-partial', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
        },
        body: JSON.stringify(payload),
        keepalive: true
      }).then(function(res) {
        if (res.ok) {
          lastSentSignature = currentSignature;
        }
      }).catch(function() {
        try {
          fetch('/shop/checkout/track-partial', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload),
            keepalive: true
          }).then(function(r) {
            if (r.ok) lastSentSignature = currentSignature;
          }).catch(function(){});
        } catch(e) {}
      });
    } catch(e) {}
  }
  window.captureAbandonedCart = captureAbandonedCart;

  function scheduleCapture(delay) {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(function() {
      captureAbandonedCart(false);
    }, delay || 600);
  }

  function normalizeVariantVal(str) {
    if (str === null || str === undefined) return '';
    try { str = decodeURIComponent(String(str)); } catch(e) {}
    return String(str)
      .trim()
      .toLowerCase()
      .replace(/[أإآ]/g, 'ا')
      .replace(/[ة]/g, 'ه')
      .replace(/[ى]/g, 'ي')
      .replace(/\s+/g, ' ');
  }

  function restoreProductPageSelections(itemData) {
    if (!itemData) return false;
    var restored = false;

    function highlightVariantBtn(inputEl) {
      if (!inputEl) return;
      var parent = inputEl.parentElement;
      var btn = parent ? parent.querySelector('.variant-btn') : null;
      var container = inputEl.closest('.size-group-container, .color-group-container, .cv-group-container') || (parent ? parent.parentElement : null);
      if (container) {
        container.querySelectorAll('.variant-btn').forEach(function(b) {
          b.classList.remove('selected', 'active');
          b.style.removeProperty('border-color');
          b.style.removeProperty('background-color');
          b.style.removeProperty('color');
          b.style.removeProperty('box-shadow');
          b.style.removeProperty('font-weight');
        });
      }
      if (btn) {
        btn.classList.add('selected', 'active');
        btn.style.setProperty('border-color', '#2563eb', 'important');
        btn.style.setProperty('background-color', '#eff6ff', 'important');
        btn.style.setProperty('color', '#2563eb', 'important');
        btn.style.setProperty('box-shadow', '0 0 0 2px rgba(37, 99, 235, 0.25)', 'important');
        btn.style.setProperty('font-weight', '700', 'important');
      }
    }

    // استعادة المقاس
    var sizesToSelect = itemData.sizePieces || [];
    if (sizesToSelect.length === 0 && itemData.selectedSize) {
      sizesToSelect = String(itemData.selectedSize).split(/[|,]/).map(function(s) {
        return s.replace(/^ق\d+:\s*/, '').trim();
      }).filter(Boolean);
    }

    sizesToSelect.forEach(function(sz, pieceIdx) {
      var normSz = normalizeVariantVal(sz);
      if (!normSz) return;

      var pieceInputs = document.querySelectorAll('input[name="product_size_' + pieceIdx + '"], input[name="product_size"], input[name="size"]');
      if (pieceInputs.length === 0) {
        pieceInputs = document.querySelectorAll('input[name*="size"]');
      }

      var matchedInput = null;
      pieceInputs.forEach(function(inp) {
        if (!matchedInput && normalizeVariantVal(inp.value) === normSz) {
          matchedInput = inp;
        }
      });

      if (matchedInput) {
        matchedInput.checked = true;
        highlightVariantBtn(matchedInput);
        var sizeLbl = document.getElementById('sizeSelectedLabel_' + pieceIdx);
        if (sizeLbl) sizeLbl.textContent = sz;

        matchedInput.dispatchEvent(new Event('change', { bubbles: true }));
        matchedInput.dispatchEvent(new Event('input', { bubbles: true }));
        restored = true;

        if (typeof window.updateVariantAvailability === 'function') {
          try { window.updateVariantAvailability(pieceIdx); } catch(e) {}
        }
      }

      var sel = document.querySelector('select[name="size"], select[name="product_size"]');
      if (sel) {
        for (var si = 0; si < sel.options.length; si++) {
          if (normalizeVariantVal(sel.options[si].value) === normSz || normalizeVariantVal(sel.options[si].text) === normSz) {
            if (sel.selectedIndex !== si) {
              sel.selectedIndex = si;
              sel.dispatchEvent(new Event('change', { bubbles: true }));
              restored = true;
            }
            break;
          }
        }
      }
    });

    // استعادة اللون
    var colorsToSelect = itemData.colorPieces || [];
    if (colorsToSelect.length === 0 && itemData.selectedColor) {
      colorsToSelect = String(itemData.selectedColor).split(/[|,]/).map(function(c) {
        return c.replace(/^ق\d+:\s*/, '').trim();
      }).filter(Boolean);
    }

    colorsToSelect.forEach(function(col, pieceIdx) {
      var normCol = normalizeVariantVal(col);
      if (!normCol) return;

      var pieceInputs = document.querySelectorAll('input[name="product_color_' + pieceIdx + '"], input[name="product_color"], input[name="color"]');
      if (pieceInputs.length === 0) {
        pieceInputs = document.querySelectorAll('input[name*="color"]');
      }

      var matchedInput = null;
      pieceInputs.forEach(function(inp) {
        if (!matchedInput && normalizeVariantVal(inp.value) === normCol) {
          matchedInput = inp;
        }
      });

      if (matchedInput) {
        matchedInput.checked = true;
        highlightVariantBtn(matchedInput);
        var colLbl = document.getElementById('colorSelectedLabel_' + pieceIdx);
        if (colLbl) colLbl.textContent = col;

        matchedInput.dispatchEvent(new Event('change', { bubbles: true }));
        matchedInput.dispatchEvent(new Event('input', { bubbles: true }));
        restored = true;

        if (typeof window.updateVariantAvailability === 'function') {
          try { window.updateVariantAvailability(pieceIdx); } catch(e) {}
        }
      }

      var sel = document.querySelector('select[name="color"], select[name="product_color"]');
      if (sel) {
        for (var ci = 0; ci < sel.options.length; ci++) {
          if (normalizeVariantVal(sel.options[ci].value) === normCol || normalizeVariantVal(sel.options[ci].text) === normCol) {
            if (sel.selectedIndex !== ci) {
              sel.selectedIndex = ci;
              sel.dispatchEvent(new Event('change', { bubbles: true }));
              restored = true;
            }
            break;
          }
        }
      }
    });

    // استعادة الخيارات المخصصة
    if (itemData.options && typeof itemData.options === 'object') {
      Object.keys(itemData.options).forEach(function(optKey) {
        var rawVal = itemData.options[optKey];
        if (!rawVal) return;

        // دعم مطابقة واسترجاع القطع المتعددة والخيارات المفصولة بـ |
        var piecesVals = String(rawVal).split(/[|,]/).map(function(p) {
          return normalizeVariantVal(p.replace(/^ق\d+:\s*/, '').trim());
        }).filter(Boolean);

        piecesVals.forEach(function(cleanVal, pieceIdx) {
          if (!cleanVal) return;
          var pieceInputs = document.querySelectorAll('input[name$="_' + pieceIdx + '"][name^="product_cv_"], input[data-piece="' + pieceIdx + '"][name^="product_cv_"]');
          if (pieceInputs.length === 0) {
            pieceInputs = document.querySelectorAll('input[name^="product_cv_"]');
          }

          var matched = false;
          pieceInputs.forEach(function(inp) {
            if (!matched && normalizeVariantVal(inp.value) === cleanVal) {
              var inpName = inp.getAttribute('data-name');
              if (!inpName || inpName.startsWith('product_cv_') || optKey === 'خيار إضافي' || optKey.startsWith('product_cv_') || inpName === optKey) {
                inp.checked = true;
                highlightVariantBtn(inp);
                inp.dispatchEvent(new Event('change', { bubbles: true }));
                inp.dispatchEvent(new Event('input', { bubbles: true }));
                restored = true;
                matched = true;
              }
            }
          });
        });
      });
    }

    if (typeof window.updateVariantAvailability === 'function') {
      var totalPieces = parseInt(itemData.qty || itemData.quantity || 1);
      for (var pIdx = 0; pIdx < totalPieces; pIdx++) {
        try { window.updateVariantAvailability(pIdx); } catch(e) {}
      }
    }

    if (typeof window.updateStockIndicator === 'function') {
      try { window.updateStockIndicator(); } catch(e) {}
    }

    return restored;
  }

  window.restoreProductPageRecoveredSelections = function() {
    var raw = sessionStorage.getItem('fo_recovered_data');
    var data = null;
    try { data = JSON.parse(raw); } catch(e) {}
    if (!data) {
      try {
        var localCart = JSON.parse(localStorage.getItem('bird_cart') || '[]');
        if (Array.isArray(localCart) && localCart.length > 0) {
          data = { items: localCart, qty: localCart[0].qty || localCart[0].quantity || 1 };
        }
      } catch(e) {}
    }

    try {
      var urlParams = new URLSearchParams(window.location.search);
      var urlSize = urlParams.get('recovered_size');
      var urlColor = urlParams.get('recovered_color');
      if (urlSize) { try { urlSize = decodeURIComponent(urlSize); } catch(e) {} }
      if (urlColor) { try { urlColor = decodeURIComponent(urlColor); } catch(e) {} }

      if (urlSize || urlColor) {
        data = data || { items: [{}] };
        if (!data.items || !data.items[0]) data.items = [{}];
        if (urlSize) {
          data.items[0].selectedSize = urlSize;
          data.items[0].sizePieces = [urlSize];
        }
        if (urlColor) {
          data.items[0].selectedColor = urlColor;
          data.items[0].colorPieces = [urlColor];
        }
      }
    } catch(e) {}

    if (data && data.items && data.items[0]) {
      return restoreProductPageSelections(data.items[0]);
    }
    return false;
  };

  function restoreRecoveredData() {
    var raw = sessionStorage.getItem('fo_recovered_data');
    var data = null;
    try {
      data = JSON.parse(raw);
    } catch(e) {}
    if (!data) {
      try {
        var localCart = JSON.parse(localStorage.getItem('bird_cart') || '[]');
        if (Array.isArray(localCart) && localCart.length > 0) {
          data = { items: localCart, qty: localCart[0].qty || localCart[0].quantity || 1 };
        }
      } catch(e) {}
    }

    try {
      var urlParams = new URLSearchParams(window.location.search);
      var urlSize = urlParams.get('recovered_size');
      var urlColor = urlParams.get('recovered_color');
      if (urlSize) { try { urlSize = decodeURIComponent(urlSize); } catch(e) {} }
      if (urlColor) { try { urlColor = decodeURIComponent(urlColor); } catch(e) {} }

      if (urlSize || urlColor) {
        data = data || { items: [{}] };
        if (!data.items || !data.items[0]) data.items = [{}];
        if (urlSize) {
          data.items[0].selectedSize = urlSize;
          data.items[0].sizePieces = [urlSize];
        }
        if (urlColor) {
          data.items[0].selectedColor = urlColor;
          data.items[0].colorPieces = [urlColor];
        }
      }
    } catch(e) {}
    if (!data) return;

    var firstItem = (data.items && data.items[0]) ? data.items[0] : null;
    var needsVariants = Boolean(firstItem && (firstItem.selectedSize || firstItem.selectedColor || firstItem.options || (firstItem.sizePieces && firstItem.sizePieces.length) || (firstItem.colorPieces && firstItem.colorPieces.length)));

    function applyData() {
      var govMatched = false;
      var variantsDone = false;

      var phoneInputs = document.querySelectorAll('#phoneInput, input[name="phone"], #quickPhone, input[type="tel"]');
      if (data.phone) {
        phoneInputs.forEach(function(inp) {
          if (inp && !inp.value) {
            inp.value = data.phone;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
          }
        });
      }

      var nameInputs = document.querySelectorAll('#nameInput, input[name="name"], #quickName, input[name="customer_name"]');
      if (data.name) {
        nameInputs.forEach(function(inp) {
          if (inp && !inp.value) {
            inp.value = data.name;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
          }
        });
      }

      var addrInputs = document.querySelectorAll('#addressInput, input[name="address"], #quickAddress, textarea[name="address"]');
      if (data.address) {
        addrInputs.forEach(function(inp) {
          if (inp && !inp.value) {
            inp.value = data.address;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
          }
        });
      }

      var govSelects = document.querySelectorAll('#governorateSelect, #quickGovernorateSelect, select[name="governorate_id"]');
      if (data.governorate) {
        var govSearch = String(data.governorate).trim().toLowerCase();
        govSelects.forEach(function(sel) {
          if (sel && sel.options && sel.options.length > 1) {
            for (var i = 0; i < sel.options.length; i++) {
              var optText = sel.options[i].text.toLowerCase();
              if (optText.indexOf(govSearch) !== -1 || govSearch.indexOf(optText) !== -1) {
                if (sel.selectedIndex !== i) {
                  sel.selectedIndex = i;
                  sel.dispatchEvent(new Event('change', { bubbles: true }));
                }
                govMatched = true;
                break;
              }
            }
          }
        });
      } else {
        govMatched = true;
      }

      if (isProductPage() && data.qty && data.qty >= 1) {
        var qtyInput = document.getElementById('productQtyInput') || 
                       document.getElementById('productQty') || 
                       document.querySelector('input[name="quantity"]');
        if (qtyInput && parseInt(qtyInput.value) !== parseInt(data.qty)) {
          qtyInput.value = data.qty;
          qtyInput.dispatchEvent(new Event('input', { bubbles: true }));
          qtyInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }

      // استعادة المتغيرات (المقاس واللون) في صفحة المنتج
      if (isProductPage() && firstItem) {
        variantsDone = restoreProductPageSelections(firstItem);
      }

      return {
        govMatched: govMatched,
        variantsDone: variantsDone
      };
    }

    applyData();

    var retries = 0;
    var timer = setInterval(function() {
      retries++;
      var status = applyData();
      var variantsReady = !needsVariants || status.variantsDone;
      if ((status.govMatched && variantsReady) || retries >= 30) {
        clearInterval(timer);
      }
    }, 300);

    if (!window.__RECOVERED_TOAST_SHOWN__) {
      window.__RECOVERED_TOAST_SHOWN__ = true;
    }
  }

  function attachListeners() {
    var phoneInputs = document.querySelectorAll('#phoneInput, input[name="phone"], #quickPhone, input[type="tel"]');
    phoneInputs.forEach(function(input) {
      input.addEventListener('input', function(e) {
        var clean = e.target.value.replace(/\D/g, '');
        if (clean.length >= 10) {
          scheduleCapture(600);
        }
      });
      input.addEventListener('blur', function() {
        captureAbandonedCart(false);
      });
      input.addEventListener('change', function() {
        captureAbandonedCart(false);
      });
    });

    var textInputs = document.querySelectorAll('#nameInput, input[name="name"], #addressInput, input[name="address"], textarea[name="address"]');
    textInputs.forEach(function(input) {
      input.addEventListener('input', function() {
        scheduleCapture(800);
      });
      input.addEventListener('blur', function() {
        captureAbandonedCart(false);
      });
    });

    var govSelects = document.querySelectorAll('#governorateSelect, #quickGovernorateSelect, select[name="governorate"], select[name="governorate_id"]');
    govSelects.forEach(function(select) {
      select.addEventListener('change', function() {
        captureAbandonedCart(false);
      });
    });

    var qtyInputs = document.querySelectorAll('#productQtyInput, #productQty, input[name="quantity"]');
    qtyInputs.forEach(function(inp) {
      inp.addEventListener('input', function() { scheduleCapture(500); });
      inp.addEventListener('change', function() { scheduleCapture(400); });
    });

    var qtyButtons = document.querySelectorAll('.qty-btn, .qty-plus, .qty-minus, #qtyPlus, #qtyMinus, [data-action="increase-qty"], [data-action="decrease-qty"]');
    qtyButtons.forEach(function(btn) {
      btn.addEventListener('click', function() {
        setTimeout(function() { scheduleCapture(400); }, 150);
      });
    });

    // مراقبة تغيير المقاس أو اللون أو الخيارات في صفحة المنتج
    var variantInputs = document.querySelectorAll('input[name*="size"], input[name*="color"], input[name^="product_cv_"], select[name*="size"], select[name*="color"], .variant-btn, .variant-option');
    variantInputs.forEach(function(inp) {
      inp.addEventListener('change', function() { scheduleCapture(300); });
      inp.addEventListener('click', function() { setTimeout(function() { scheduleCapture(300); }, 150); });
    });

    if (typeof window.changeProductQty === 'function') {
      var originalChangeQty = window.changeProductQty;
      window.changeProductQty = function(delta) {
        originalChangeQty.apply(this, arguments);
        setTimeout(function() { scheduleCapture(400); }, 150);
      };
    }

    window.addEventListener('visibilitychange', function() {
      if (document.visibilityState === 'hidden' && !window.__orderSubmitted) {
        captureAbandonedCart(true);
      }
    });
    window.addEventListener('pagehide', function() {
      if (!window.__orderSubmitted) captureAbandonedCart(true);
    });
    window.addEventListener('beforeunload', function() {
      if (!window.__orderSubmitted) captureAbandonedCart(true);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
      attachListeners();
      restoreRecoveredData();
    });
  } else {
    attachListeners();
    restoreRecoveredData();
  }
})();
</script>
HTML;

        if (stripos($html, '</body>') !== false) {
            $html = str_ireplace('</body>', $autoCaptureScript . "\n</body>", $html);
        } else {
            $html .= "\n" . $autoCaptureScript;
        }

        // إظهار شريط تنبيه واضح إذا كانت الصفحة معاينة مسودة خاصة
        if ($request->filled('preview_token')) {
            $previewBanner = <<<HTML
<div id="draftPreviewBanner" style="position: sticky; top: 0; z-index: 999999; background: linear-gradient(90deg, #f59e0b, #d97706); color: #ffffff; padding: 10px 16px; font-family: 'Cairo', sans-serif; font-size: 13px; font-weight: 700; text-align: center; box-shadow: 0 4px 12px rgba(0,0,0,0.15); display: flex; align-items: center; justify-content: center; gap: 8px;">
  <span>⚠️ هذه مسودة معاينة خاصة لـ فاست اوردر - المنتج غير معروض للجمهور حتى الآن</span>
</div>
HTML;
            if (stripos($html, '<body') !== false) {
                $html = preg_replace('/(<body[^>]*>)/i', '$1' . "\n" . $previewBanner, $html, 1);
            }
        }

        return response($html)->header('Content-Type', 'text/html');
    }

    /**
     * Generate dynamic sitemap.xml for the tenant (with product images & lastmod).
     */
    public function sitemap(Request $request)
    {
        $tenant = app()->bound(\App\Models\Tenant::class) ? app(\App\Models\Tenant::class) : null;
        $host = $request->getSchemeAndHttpHost();
        $cacheKey = 'store_sitemap_xml_' . ($tenant?->id ?? md5($host));

        $xml = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($host) {
            $xmlEsc = fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $categories = Category::orderBy('id')->get(['id', 'name', 'name_ar', 'updated_at']);
            $products = Product::where('is_active', true)
                ->orderByDesc('updated_at')
                ->get(['id', 'name', 'main_image_path', 'image_url', 'updated_at']);

            $latestDate = $products->first()?->updated_at?->format('Y-m-d') ?: now()->format('Y-m-d');

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

            // Main Home
            $out .= "  <url>\n";
            $out .= '    <loc>' . $xmlEsc($host . '/') . "</loc>\n";
            $out .= '    <lastmod>' . $latestDate . "</lastmod>\n";
            $out .= "    <priority>1.0</priority>\n";
            $out .= "    <changefreq>daily</changefreq>\n";
            $out .= "  </url>\n";

            // Products List
            $out .= "  <url>\n";
            $out .= '    <loc>' . $xmlEsc($host . '/shop/products.html') . "</loc>\n";
            $out .= '    <lastmod>' . $latestDate . "</lastmod>\n";
            $out .= "    <priority>0.9</priority>\n";
            $out .= "    <changefreq>daily</changefreq>\n";
            $out .= "  </url>\n";

            // Categories List
            $out .= "  <url>\n";
            $out .= '    <loc>' . $xmlEsc($host . '/shop/categories.html') . "</loc>\n";
            $out .= '    <lastmod>' . $latestDate . "</lastmod>\n";
            $out .= "    <priority>0.8</priority>\n";
            $out .= "    <changefreq>weekly</changefreq>\n";
            $out .= "  </url>\n";

            // Contact Page
            $out .= "  <url>\n";
            $out .= '    <loc>' . $xmlEsc($host . '/shop/contact.html') . "</loc>\n";
            $out .= "    <priority>0.5</priority>\n";
            $out .= "    <changefreq>monthly</changefreq>\n";
            $out .= "  </url>\n";

            // Categories URLs
            foreach ($categories as $category) {
                $catMod = $category->updated_at?->format('Y-m-d') ?: $latestDate;
                $out .= "  <url>\n";
                $out .= '    <loc>' . $xmlEsc($host . '/shop/category-products.html?category_id=' . $category->id) . "</loc>\n";
                $out .= '    <lastmod>' . $catMod . "</lastmod>\n";
                $out .= "    <priority>0.7</priority>\n";
                $out .= "    <changefreq>weekly</changefreq>\n";
                $out .= "  </url>\n";
            }

            // Products URLs with Google Image Sitemap extension
            foreach ($products as $product) {
                $prodMod = $product->updated_at?->format('Y-m-d') ?: $latestDate;
                $imgUrl = Product::resolveImageUrl($product->main_image_path ?: $product->image_url);
                $out .= "  <url>\n";
                $out .= '    <loc>' . $xmlEsc($host . '/shop/product.html?id=' . $product->id) . "</loc>\n";
                $out .= '    <lastmod>' . $prodMod . "</lastmod>\n";
                $out .= "    <priority>0.85</priority>\n";
                $out .= "    <changefreq>daily</changefreq>\n";
                if ($imgUrl && str_starts_with($imgUrl, 'http')) {
                    $out .= "    <image:image>\n";
                    $out .= '      <image:loc>' . $xmlEsc($imgUrl) . "</image:loc>\n";
                    $out .= '      <image:title>' . $xmlEsc((string) $product->name) . "</image:title>\n";
                    $out .= "    </image:image>\n";
                }
                $out .= "  </url>\n";
            }

            $out .= '</urlset>';
            return $out;
        });

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=1800');
    }

    /**
     * Serve dynamic robots.txt pointing to the tenant's own sitemap and allowing Search & AI crawlers.
     */
    public function robots(Request $request)
    {
        $host = $request->getSchemeAndHttpHost();

        $content = "User-agent: *\n";
        $content .= "Allow: /\n";
        $content .= "Disallow: /admin/\n";
        $content .= "Disallow: /api/\n";
        $content .= "Disallow: /cart\n";
        $content .= "Disallow: /checkout\n";
        $content .= "Disallow: /order-success\n";
        $content .= "Disallow: /account\n";
        $content .= "Disallow: /storage/*.php\n\n";

        $aiBots = ['Googlebot', 'Bingbot', 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'Google-Extended', 'PerplexityBot', 'ClaudeBot', 'Claude-SearchBot', 'anthropic-ai', 'Applebot-Extended', 'Meta-ExternalAgent'];
        foreach ($aiBots as $bot) {
            $content .= "User-agent: {$bot}\nAllow: /\nDisallow: /admin/\n\n";
        }

        $content .= "Sitemap: {$host}/sitemap.xml\n";
        $content .= "# LLMs Catalog: {$host}/llms.txt\n";

        return response($content, 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Serve dynamic llms.txt for AI Search engines (ChatGPT, Gemini, Perplexity, Claude) per tenant store.
     */
    public function llmsTxt(Request $request)
    {
        return $this->buildStoreLlmsResponse($request, false);
    }

    /**
     * Serve full product catalog in llms-full.txt for AI Search engines per tenant store.
     */
    public function llmsFullTxt(Request $request)
    {
        return $this->buildStoreLlmsResponse($request, true);
    }

    protected function buildStoreLlmsResponse(Request $request, bool $full)
    {
        $tenant = app()->bound(\App\Models\Tenant::class) ? app(\App\Models\Tenant::class) : null;
        $host = $request->getSchemeAndHttpHost();
        $cacheKey = 'store_llms_' . ($full ? 'full_' : 'short_') . ($tenant?->id ?? md5($host));

        $body = \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($tenant, $host, $full) {
            $storeName = Setting::get('store_name') ?: ($tenant?->name ?? 'متجر إلكتروني');
            $storeDesc = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) Setting::get('store_description', ''))));
            if ($storeDesc === '') {
                $storeDesc = "متجر {$storeName} الإلكتروني في مصر — تسوق أونلاين مع الدفع عند الاستلام والتوصيل لجميع المحافظات.";
            }
            $phone = Setting::get('phone', '');
            $whatsapp = Setting::get('whatsapp', '');

            $categories = Category::orderBy('id')->get(['id', 'name', 'name_ar']);
            $productsQuery = Product::with('category')
                ->where('is_active', true)
                ->orderByDesc('updated_at');

            if (!$full) {
                $productsQuery->limit(80);
            } else {
                $productsQuery->limit(500);
            }
            $products = $productsQuery->get(['id', 'category_id', 'name', 'description', 'price', 'price_before', 'price_after', 'stock', 'sizes', 'colors', 'shipping_type', 'main_image_path', 'image_url']);

            $lines = [];
            $lines[] = "# {$storeName}";
            $lines[] = "";
            $lines[] = "> {$storeDesc}";
            $lines[] = "";
            $lines[] = "## معلومات المتجر";
            $lines[] = "- **اسم المتجر**: {$storeName}";
            $lines[] = "- **رابط المتجر**: {$host}/";
            $lines[] = "- **الدولة والعملة**: مصر — الجنيه المصري (EGP)";
            $lines[] = "- **طريقة الدفع والتوصيل**: الدفع عند الاستلام (Cash on Delivery) مع الشحن لجميع محافظات مصر.";
            if ($phone) {
                $lines[] = "- **الهاتف**: {$phone}";
            }
            if ($whatsapp) {
                $lines[] = "- **واتساب**: {$whatsapp}";
            }
            $lines[] = "- **خريطة الموقع**: {$host}/sitemap.xml";
            $lines[] = "- **الكتالوج الكامل للذكاء الاصطناعي**: {$host}/llms-full.txt";
            $lines[] = "- **المنصة المشغّلة**: فاست أوردر (Fast Order — https://fast-order-eg.tech)";
            $lines[] = "";

            if ($categories->isNotEmpty()) {
                $lines[] = "## أقسام المتجر";
                foreach ($categories as $cat) {
                    $cName = $cat->name_ar ?: $cat->name;
                    $lines[] = "- [{$cName}]({$host}/shop/category-products.html?category_id={$cat->id})";
                }
                $lines[] = "";
            }

            $lines[] = "## " . ($full ? "الكتالوج الكامل للمنتجات المتاحة" : "أبرز المنتجات المتاحة للشراء");
            if ($products->isEmpty()) {
                $lines[] = "- لا توجد منتجات منشورة حالياً.";
            } else {
                foreach ($products as $p) {
                    $pUrl = "{$host}/shop/product.html?id={$p->id}";
                    $pPrice = (int) round((float) ($p->price_after ?? $p->price ?? 0));
                    $pOld = (int) round((float) ($p->price_before ?? 0));
                    $pStock = $p->stock > 0 ? 'متوفر' : 'غير متوفر حالياً';
                    $pCat = $p->category?->name_ar ?: ($p->category?->name ?: '');
                    $pDesc = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $p->description)));

                    if (!$full) {
                        $shortDesc = $pDesc !== '' ? (' — ' . Str::limit($pDesc, 110)) : '';
                        $priceInfo = $pOld > $pPrice ? "{$pPrice} ج.م (بدلاً من {$pOld} ج.م)" : "{$pPrice} ج.م";
                        $lines[] = "- [{$p->name}]({$pUrl}): {$priceInfo} ({$pStock}){$shortDesc}";
                    } else {
                        $lines[] = "### {$p->name}";
                        $lines[] = "- **الرابط المباشر**: {$pUrl}";
                        if ($pCat !== '') {
                            $lines[] = "- **القسم**: {$pCat}";
                        }
                        $lines[] = "- **السعر**: {$pPrice} ج.م" . ($pOld > $pPrice ? " (السعر قبل الخصم: {$pOld} ج.م)" : '');
                        $lines[] = "- **الحالة**: {$pStock}" . ($p->shipping_type === 'free' ? ' — شحن مجاني' : '');
                        $colorList = collect(is_array($p->colors) ? $p->colors : [])
                            ->map(fn($c) => is_array($c) ? ($c['name'] ?? '') : (string) $c)
                            ->filter()->values()->all();
                        if (!empty($colorList)) {
                            $lines[] = "- **الألوان المتاحة**: " . implode('، ', $colorList);
                        }
                        $sizeList = collect(is_array($p->sizes) ? $p->sizes : [])
                            ->map(fn($s) => is_string($s) ? trim($s) : '')
                            ->filter()->values()->all();
                        if (!empty($sizeList)) {
                            $lines[] = "- **المقاسات المتاحة**: " . implode('، ', $sizeList);
                        }
                        if ($pDesc !== '') {
                            $lines[] = "- **الوصف**: " . Str::limit($pDesc, 450);
                        }
                        $lines[] = "";
                    }
                }
            }

            return implode("\n", $lines) . "\n";
        });

        return response($body, 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=1800');
    }

    /**
     * Serve the enhanced cart page.
     */
    public function cart(Request $request)
    {
        return $this->servePage($request, 'cart.html');
    }
}
