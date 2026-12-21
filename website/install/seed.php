<?php
/**
 * Starting content. Everything here can be changed later in the admin panel.
 * Sample products carry is_sample and sample pandits carry is_demo, so both can be removed in one click.
 */
if (!defined('ROOT')) { exit; }

use App\Core\DB;
use App\Services\{Commission, Orders, Settings};

const ART = 'assets/img/art/';

/** Turns short text into HTML: a blank line starts a paragraph, "## " a heading, "- " a list item, **bold**. */
function seed_html(string $t): string
{
    $o = '';
    $ul = false;
    foreach (preg_split('/\n/', trim($t)) as $l) {
        $l = trim($l);
        $x = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', e($l));
        if ($ul && !str_starts_with($l, '- ')) { $o .= '</ul>'; $ul = false; }
        if ($l === '') { continue; }
        if (str_starts_with($l, '## ')) { $o .= '<h2>' . substr($x, 3) . '</h2>'; }
        elseif (str_starts_with($l, '- ')) { $o .= ($ul ? '' : '<ul>') . '<li>' . substr($x, 2) . '</li>'; $ul = true; }
        else { $o .= "<p>$x</p>"; }
    }
    return $o . ($ul ? '</ul>' : '');
}

function seed_content(array $c, bool $samples): string
{
    // ---- Settings ----------------------------------------------------------
    $set = [
        'site_name' => $c['site_name'], 'tagline' => 'Everything for Pooja, Festivals & Spiritual Living.', 'announcement' => 'Aastha ka har saamaan, ek hi jagah.', 'phone' => $c['phone'], 'whatsapp' => $c['phone'],
        'contact_email' => $c['email'], 'admin_email' => $c['admin_email'], 'mail_from' => $c['email'], 'hours' => '', 'address' => '',
        'founder' => 'Uttam Gupta', 'founder_role' => 'Numerology · Astrology · Vastu Shastra · Spiritual Growth', 'founder_quote' => '“Hamara maksad hai ki har parivar ko shuddh samagri aur sahi salah ek hi jagah mile.”',
        'shipping_fee' => '60', 'free_shipping_over' => '999', 'shipping_per_kg' => '30', 'plant_shipping_fee' => '80', 'plants_allowed_only' => '0', 'return_days' => '7', 'prices_include_gst' => '1', 'store_state' => 'Uttar Pradesh', 'invoice_note' => 'Dhanyavaad! Shubh Labh.',
        'booking_lead_hours' => '12', 'booking_window_days' => '90', 'booking_buffer_minutes' => '30',
        'mail_method' => 'smtp', 'smtp_port' => '465', 'smtp_encryption' => 'ssl', 'whatsapp_enabled' => '0', 'whatsapp_lang' => 'en', 'whatsapp_api_version' => 'v23.0',
        'seo_title' => $c['site_name'] . ': pooja samagri, gifts and Pandit booking online', 'seo_description' => 'Buy pooja samagri, havan samagri, festival products, spiritual gifts and plants online, and book Pandit Ji for pooja at home.', 'seo_index' => '1',
        'cron_token' => bin2hex(random_bytes(20)),
    ];
    foreach ($set as $k => $v) { Settings::set($k, $v); }

    // ---- Product categories: name => [art, description, [subcategory, ...]] --
    $tree = [
        'Pooja Samagri' => ['thali', 'Roz ki puja aur har vrat-tyohar ke liye shuddh samagri.', ['Pooja Thali', 'Brass Diya', 'Kalash', 'Panchpatra', 'Bell', 'Shankh', 'Agarbatti', 'Dhoop', 'Camphor', 'Cotton Wicks', 'Roli', 'Kumkum', 'Chandan', 'Haldi', 'Akshat', 'Moli', 'Janeu', 'Gangajal', 'Supari', 'Coconut', 'Pooja Flowers', 'Brass Idols', 'Copper Utensils', 'Rudraksha Mala']],
        'Havan Samagri' => ['havan', 'Havan kund, samidha, ghee aur samagri, ek hi jagah.', ['Havan Samagri', 'Havan Kund', 'Havan Wood', 'Mango Wood', 'Cow Dung Cakes', 'Ghee', 'Samidha', 'Havan Cups', 'Havan Spoon', 'Navgraha Samagri', 'Havan Powder', 'Special Havan Kits']],
        'Ready-made Pooja Kits' => ['kit', 'Puri samagri list ke saath taiyaar kit.', ['Griha Pravesh Kit', 'Satyanarayan Pooja Kit', 'Ganesh Pooja Kit', 'Lakshmi Pooja Kit', 'Shiv Pooja Kit', 'Rudrabhishek Kit', 'Navratri Pooja Kit', 'Diwali Pooja Kit', 'Marriage Pooja Kit', 'Vastu Pooja Kit', 'Daily Pooja Kit']],
        'Festival Products' => ['lantern', 'Diwali se Holi tak, har tyohar ki taiyaari.', ['Diwali Decoration', 'Rangoli', 'Toran', 'Decorative Diyas', 'Festival Gift Hampers', 'Navratri Products', 'Ganesh Chaturthi Products', 'Holi Products', 'Janmashtami Products', 'Shivratri Products', 'Raksha Bandhan Gifts', 'Karwa Chauth Products']],
        'Birthday & Party Products' => ['balloons', 'Janamdin, anniversary aur naye mehmaan ke swagat ke liye.', ['Birthday Balloons', 'Birthday Decoration Kits', 'Birthday Banners', 'Cake Toppers', 'Birthday Candles', 'Anniversary Decoration', 'Baby Shower Decoration', 'Welcome Baby Decoration', 'Theme Party Accessories', 'Return Gifts', 'Party Gift Hampers']],
        'Spiritual Gifts' => ['bracelet', 'Dil se diye jaane wale arthpurn gifts.', ['Rudraksha', 'Spiritual Bracelets', 'Crystal Bracelets', 'Religious Idols', 'Spiritual Books', 'Yantras', 'Religious Frames', 'Mantra Accessories', 'Gift Hampers']],
        'Potted Plants & Gardening' => ['moneyplant', 'Ghar aur office ke liye paudhe, gamle aur bagwani ka saamaan.', ['Indoor Plants', 'Outdoor Plants', 'Air Purifying Plants', 'Tulsi Plants', 'Money Plants', 'Jade Plants', 'Lucky Bamboo', 'Peace Lily', 'Snake Plants', 'Succulents', 'Cactus', 'Bonsai', 'Flowering Plants', 'Ceramic Pots', 'Decorative Pots', 'Hanging Pots', 'Plant Stands', 'Gardening Accessories', 'Soil & Fertilizers']],
        'Expert Consultancy' => ['kundli', 'Numerology, astrology aur vastu par saral bhasha mein margdarshan.', ['Numerology', 'Astrology', 'Vastu Shastra']],
        'Digital Downloads' => ['ebook', 'Pooja vidhi, mantra books aur calendars. Payment ke turant baad download.', ['Pooja Vidhi PDF', 'Mantra Books', 'Spiritual E-Books', 'Digital Calendars', 'Pooja Guides']],
    ];
    $sub = ['Brass Diya' => 'diya', 'Kalash' => 'kalash', 'Bell' => 'bell', 'Shankh' => 'shankh', 'Agarbatti' => 'dhoop', 'Dhoop' => 'dhoop', 'Rudraksha Mala' => 'mala', 'Gangajal' => 'bottle', 'Rangoli' => 'rangoli', 'Toran' => 'toran', 'Decorative Diyas' => 'diya', 'Birthday Candles' => 'cake', 'Cake Toppers' => 'cake', 'Yantras' => 'yantra', 'Crystal Bracelets' => 'crystal', 'Rudraksha' => 'mala', 'Gift Hampers' => 'hamper', 'Festival Gift Hampers' => 'hamper', 'Party Gift Hampers' => 'hamper', 'Spiritual Books' => 'ebook', 'Tulsi Plants' => 'tulsi', 'Lucky Bamboo' => 'bamboo', 'Snake Plants' => 'snakeplant', 'Succulents' => 'succulent', 'Cactus' => 'succulent', 'Jade Plants' => 'succulent', 'Ceramic Pots' => 'pot', 'Decorative Pots' => 'pot', 'Hanging Pots' => 'pot', 'Numerology' => 'phone', 'Roli' => 'bowls', 'Kumkum' => 'bowls', 'Chandan' => 'bowls', 'Haldi' => 'bowls', 'Akshat' => 'bowls'];
    $cat = [];
    $n = 0;
    foreach ($tree as $name => [$art, $desc, $subs]) {
        $id = $cat[$name] = DB::insert('product_categories', ['name' => $name, 'slug' => unique_slug('product_categories', $name), 'image' => ART . $art . '.svg', 'description' => $desc, 'meta_description' => $desc . ' ' . $c['site_name'] . ' se online kharidein.', 'sort_order' => ++$n]);
        foreach ($subs as $i => $s) { $cat["$name/$s"] = DB::insert('product_categories', ['parent_id' => $id, 'name' => $s, 'slug' => unique_slug('product_categories', $s), 'image' => ART . ($sub[$s] ?? $art) . '.svg', 'sort_order' => $i + 1]); }
    }
    foreach (['festival' => 'Festival Products', 'plants' => 'Potted Plants & Gardening', 'party' => 'Birthday & Party Products', 'gifts' => 'Spiritual Gifts'] as $k => $v) { Settings::set('collection_' . $k, (string)$cat[$v]); }
    Settings::set('kit_category', (string)$cat['Pooja Samagri']);

    // ---- Sample products -----------------------------------------------------
    $prod = [];
    if ($samples) {
        $P = 'Pooja Samagri/'; $H = 'Havan Samagri/'; $K = 'Ready-made Pooja Kits/'; $F = 'Festival Products/'; $B = 'Birthday & Party Products/'; $G = 'Spiritual Gifts/'; $L = 'Potted Plants & Gardening/'; $E = 'Expert Consultancy/';
        $plant = fn($bot, $h, $pot, $sun, $water, $in) => ['Botanical name' => $bot, 'Plant height' => $h, 'Pot size' => $pot, 'Pot material' => 'Plastic nursery pot', 'Sunlight requirements' => $sun, 'Watering instructions' => $water, 'Maintenance guide' => 'Sookhe patte hata dein aur mahine mein ek baar khaad dein.', 'Indoor or outdoor' => $in];
        $note = 'Ye margdarshan hai, kisi parinaam ka vaada nahi.';
        // [category, name, selling, regular, stock, art, flags (f featured, b best seller, n new), short text, list, more columns, variants]
        $items = [
            [$P . 'Brass Diya', 'Pital Diya Set (5 pieces)', 399, 499, 40, 'diya', 'fb', 'Roz ki aarti aur tyohar ke liye paanch pital ke diye.', "Paanch chhote pital ke diye, jo ghee ya tel dono mein jalaye ja sakte hain.\n- Material: pital (brass)\n- Set mein 5 diye\n- Nimbu aur namak se aasaani se saaf ho jaate hain", ['weight_grams' => 350]],
            [$P . 'Pooja Thali', 'Sampoorna Puja Thali Set', 899, 1099, 25, 'thali', 'fb', 'Thali, diya, ghanti, kalash aur katori, sab ek saath.', "Puja ki poori thali ek hi set mein. Griha-pravesh, vrat aur tyohar ke liye taiyaar.\n- Thali, diya, ghanti aur chhota kalash\n- Roli aur chawal ke liye 2 katori", ['weight_grams' => 900]],
            [$P . 'Kalash', 'Tamba Kalash', 649, 649, 30, 'kalash', '', 'Kalash sthapana aur jal arpan ke liye tambe ka kalash.', "Kalash sthapana, Navratri aur griha-pravesh ke liye.\n- Material: tamba (copper)\n- Aam ke patte aur nariyal shaamil nahi hain", ['weight_grams' => 400]],
            [$P . 'Rudraksha Mala', 'Rudraksha Mala (108 beads)', 699, 799, 35, 'mala', 'fb', 'Jaap aur dhyan ke liye 108 manko ki mala.', "Mantra jaap aur dhyan ke liye.\n- 108 manke aur 1 sumeru\n- Laal dhaage mein piroyi hui", ['weight_grams' => 80]],
            [$P . 'Dhoop', 'Natural Dhoop Batti Pack', 199, 199, 80, 'dhoop', 'b', 'Subah-shaam ki puja ke liye halki khushboo.', "Roz ki puja ke liye dhoop batti.\n- Pack mein 40 sticks\n- Dhoop stand ke saath", ['weight_grams' => 200]],
            [$P . 'Agarbatti', 'Chandan Agarbatti', 120, 150, 90, 'dhoop', 'n', 'Chandan ki khushboo wali agarbatti.', "Mandir, dhyan aur shaam ki aarti ke liye.\n- 100 sticks", ['weight_grams' => 150]],
            [$P . 'Shankh', 'Puja Shankh', 551, 651, 18, 'shankh', 'n', 'Aarti ki shuruaat ke liye shankh.', "Ghar ke mandir ke liye shankh. Prakritik hone ke kaaran rang aur aakaar mein thoda antar ho sakta hai.", ['weight_grams' => 300]],
            [$P . 'Bell', 'Pital Ghanti', 249, 299, 45, 'bell', '', 'Aarti ke liye saaf, madhur dhwani wali ghanti.', "- Material: pital (brass)\n- Haath mein pakadne wali", ['weight_grams' => 180]],
            [$P . 'Roli', 'Roli, Haldi aur Akshat Set', 149, 149, 100, 'bowls', '', 'Tilak aur puja ke liye teeno zaroori samagri.', "- Roli 50 g\n- Haldi 50 g\n- Akshat 100 g", ['weight_grams' => 220]],
            [$P . 'Gangajal', 'Gangajal (250 ml)', 99, 99, 60, 'bottle', '', 'Puja aur abhishek ke liye gangajal.', "- 250 ml ki sealed bottle", ['weight_grams' => 290]],
            [$P . 'Camphor', 'Bhimseni Kapoor (50 g)', 179, 199, 70, 'bowls', '', 'Aarti ke liye kapoor.', "- 50 g dibba\n- Bachchon ki pahunch se door rakhein", ['weight_grams' => 80]],

            [$H . 'Havan Samagri', 'Havan Samagri', 149, 179, 0, 'havan', 'fb', 'Jadi-bootiyon ka mishran, havan ke liye taiyaar.', "Havan aur yagya ke liye taiyaar mishran. Zaroorat ke hisaab se pack chunein.", ['weight_grams' => 500], [['500 g', 149, 179, 50], ['1 kg', 279, 329, 35], ['2 kg', 529, 629, 15]]],
            [$H . 'Havan Kund', 'Tamba Havan Kund', 1251, 1451, 14, 'havan', 'f', 'Ghar par chhote havan ke liye tambe ka kund.', "- Material: tamba (copper)\n- Size: lagbhag 6 x 6 inch\n- Garam hone par haath na lagayein", ['weight_grams' => 1200]],
            [$H . 'Mango Wood', 'Aam ki Lakdi (1 kg)', 129, 129, 40, 'havan', '', 'Havan ke liye sookhi aam ki lakdi.', "- 1 kg pack\n- Chhote tukdon mein kati hui", ['weight_grams' => 1000]],
            [$H . 'Havan Cups', 'Sambrani Havan Cups (12 pieces)', 199, 249, 55, 'dhoop', 'n', 'Bina kund ke, roz ka chhota havan.', "- 12 cups\n- Prayog ke liye chhoti plate saath mein", ['weight_grams' => 250]],
            [$H . 'Ghee', 'Havan ke liye Ghee (500 ml)', 449, 449, 25, 'bottle', '', 'Aahuti aur diye ke liye ghee.', "- 500 ml jar\n- Puja aur havan ke upyog ke liye", ['weight_grams' => 560]],

            [$K . 'Griha Pravesh Kit', 'Griha Pravesh Pooja Kit', 1551, 1751, 20, 'kit', 'fb', 'Naye ghar ke pravesh ki puri samagri, ek dibbe mein.', "Samagri ki chhapi list saath mein hai, taaki kuch chhoote nahi.\n- Kalash, diya, roli, haldi, akshat, moli\n- Havan samagri, kapoor, dhoop\n- Supari, janeu, gangajal\n- Phool, phal aur mithai alag se lein", ['weight_grams' => 2500]],
            [$K . 'Satyanarayan Pooja Kit', 'Satyanarayan Pooja Kit', 851, 951, 25, 'kit', 'f', 'Satyanarayan katha ke liye taiyaar kit.', "- Chowki ka kapda, kalash, moli, supari\n- Roli, haldi, akshat, dhoop\n- Katha pustak\n- Panchamrit aur prasad alag se lein", ['weight_grams' => 1400]],
            [$K . 'Diwali Pooja Kit', 'Diwali Lakshmi Pooja Kit', 1100, 1300, 30, 'kit', 'n', 'Diwali ki raat ki Lakshmi-Ganesh puja ke liye.', "- Diye, baati, roli, haldi, akshat\n- Kamal gatta, kauri, supari\n- Dhoop, kapoor, moli", ['weight_grams' => 1500]],
            [$K . 'Rudrabhishek Kit', 'Rudrabhishek Pooja Kit', 951, 1051, 18, 'kit', '', 'Shiv abhishek ke liye zaroori samagri.', "- Gangajal, chandan, bhasm\n- Moli, janeu, akshat, dhoop\n- Bel patra aur doodh taaza alag se lein", ['weight_grams' => 1300]],
            [$K . 'Daily Pooja Kit', 'Nitya Pooja Kit', 499, 549, 40, 'kit', 'b', 'Ek mahine ki roz ki puja ka saamaan.', "- Agarbatti, dhoop, baati, kapoor\n- Roli, chandan, akshat", ['weight_grams' => 700]],

            [$F . 'Toran', 'Festive Toran', 449, 499, 20, 'toran', 'fn', 'Mukhya dwar ke liye aam ke patton wala toran.', "Haath se bana toran, jise baar-baar istemal kar sakte hain.\n- Lambai: lagbhag 3 feet", ['weight_grams' => 200]],
            [$F . 'Rangoli', 'Rangoli Rang Set (10 colours)', 249, 299, 45, 'rangoli', 'b', 'Das chamakdaar rang, stencil ke saath.', "- 10 rang, har ek 50 g\n- 3 stencil", ['weight_grams' => 650]],
            [$F . 'Diwali Decoration', 'Akash Kandil Lantern', 351, 399, 30, 'lantern', 'n', 'Diwali ke liye rang-birangi kandil.', "- Kaagaz aur kapde se bani\n- Bulb aur holder shaamil nahi hain", ['weight_grams' => 300]],
            [$F . 'Festival Gift Hampers', 'Shubh Diwali Hamper', 1499, 1699, 15, 'hamper', 'f', 'Rishtedaaron aur doston ke liye taiyaar hamper.', "- Diye, dhoop, toran aur shubh-labh sticker\n- Sandesh ka card: checkout par note mein likhein", ['weight_grams' => 1200]],

            [$B . 'Birthday Balloons', 'Birthday Balloons (50 pieces)', 249, 299, 0, 'balloons', 'fb', 'Janamdin ki sajawat ke liye 50 gubbare.', "- 50 gubbare aur ek ribbon roll\n- Hawa bharne ka pump alag se lein", ['weight_grams' => 180], [['Red and gold', 249, 299, 40], ['Pink and white', 249, 299, 35], ['Blue and silver', 249, 299, 30]]],
            [$B . 'Birthday Decoration Kits', 'Happy Birthday Decoration Kit', 599, 749, 25, 'balloons', 'f', 'Banner, gubbare aur curtain, ek hi kit mein.', "- Happy Birthday banner\n- 40 gubbare\n- 2 foil curtain\n- Tape aur ribbon", ['weight_grams' => 450]],
            [$B . 'Birthday Candles', 'Cake Topper aur Candles Set', 199, 199, 50, 'cake', 'n', 'Cake ke liye sunehra topper aur 12 candles.', "- 1 topper\n- 12 candles", ['weight_grams' => 90]],
            [$B . 'Return Gifts', 'Return Gift Hampers (pack of 6)', 899, 999, 16, 'hamper', '', 'Bachchon ki party ke liye 6 chhote gift hampers.', "- 6 taiyaar packs\n- Theme checkout par note mein likhein", ['weight_grams' => 1100]],

            [$G . 'Spiritual Bracelets', 'Lucky Bracelet Combo', 999, 1299, 50, 'bracelet', 'fb', 'Apne liye ya kisi apne ke liye bracelet combo.', "New Year ke liye hamara khaas combo. Dil se diya jaane wala ek arthpurn gift.\n- Combo mein 2 bracelets\n- Stretch size, zyadatar kalaiyon par fit", ['weight_grams' => 60]],
            [$G . 'Crystal Bracelets', 'Crystal Bracelet', 699, 799, 45, 'crystal', 'n', 'Prakritik pattharon se bana saral, sundar bracelet.', "- Bead size: 8 mm\n- Stretch band\n- Prakritik patthar, isliye rang mein thoda antar ho sakta hai", ['weight_grams' => 30]],
            [$G . 'Yantras', 'Shri Yantra', 1100, 1100, 15, 'yantra', 'f', 'Ghar ke mandir ya office desk ke liye Shri Yantra.', "- Size: 4 x 4 inch\n- Sthapana vidhi ka card saath mein", ['weight_grams' => 250]],
            [$G . 'Gift Hampers', 'Spiritual Gift Hamper', 2100, 2400, 12, 'hamper', 'fb', 'Griha-pravesh, shaadi aur Diwali ke liye taiyaar hamper.', "Ek sundar dibbe mein puja aur gift ka saamaan, laal-sunehre ribbon ke saath.\n- Diya, dhoop, mala aur bracelet\n- Sandesh ka card: checkout par note mein likhein", ['weight_grams' => 1300]],

            [$L . 'Tulsi Plants', 'Tulsi ka Paudha', 199, 249, 30, 'tulsi', 'fb', 'Aangan aur balcony ke liye hari-bhari tulsi.', "Har ghar ki shobha, puja aur kadhe dono ke liye.", ['weight_grams' => 900, 'attributes' => ['Plant name' => 'Tulsi'] + $plant('Ocimum tenuiflorum', '6 to 10 inch', '4 inch', 'Roz 4 se 6 ghante dhoop', 'Mitti sookhne par, garmi mein roz', 'Outdoor')]],
            [$L . 'Money Plants', 'Money Plant', 249, 299, 0, 'moneyplant', 'fb', 'Kam dekhbhal mein badhne wali sundar bel.', "Ghar ke andar, khidki ke paas achhe se badhta hai.", ['weight_grams' => 900, 'attributes' => ['Plant name' => 'Money Plant'] + $plant('Epipremnum aureum', '6 to 8 inch', '4 inch', 'Halki, seedhi dhoop nahi', 'Hafte mein 2 baar', 'Indoor')], [['Nursery pot', 249, 299, 25], ['White ceramic pot', 449, 499, 12]]],
            [$L . 'Lucky Bamboo', 'Lucky Bamboo (2 layer)', 399, 449, 22, 'bamboo', 'n', 'Desk aur drawing room ke liye.', "Kaanch ke bowl aur pattharon ke saath aata hai.", ['weight_grams' => 700, 'attributes' => ['Plant name' => 'Lucky Bamboo'] + $plant('Dracaena sanderiana', '6 to 8 inch', '4 inch glass bowl', 'Halki roshni', 'Paani hafte mein ek baar badlein', 'Indoor')]],
            [$L . 'Snake Plants', 'Snake Plant', 349, 399, 20, 'snakeplant', 'fn', 'Vyast logon ke liye: kam paani, kam dekhbhal.', "Bedroom aur office ke liye ek saral vikalp.", ['weight_grams' => 1200, 'attributes' => ['Plant name' => 'Snake Plant'] + $plant('Dracaena trifasciata', '10 to 12 inch', '5 inch', 'Halki se tez roshni', 'Do hafte mein ek baar', 'Indoor')]],
            [$L . 'Succulents', 'Succulent Set (3 plants)', 449, 549, 18, 'succulent', '', 'Teen chhote succulents, desk ke liye.', "Teen alag kismein, gift ke liye bhi achha.", ['weight_grams' => 800, 'attributes' => ['Plant name' => 'Mixed succulents'] + $plant('Echeveria and others', '2 to 4 inch', '3 inch', 'Khidki ke paas dhoop', 'Das din mein ek baar', 'Indoor')]],
            [$L . 'Ceramic Pots', 'Ceramic Gamla', 299, 349, 26, 'pot', '', 'Chhote indoor paudhon ke liye gamla.', "- Size: 5 inch\n- Neeche paani nikalne ka chhed", ['weight_grams' => 650, 'is_plant' => 0]],

            [$E . 'Numerology', 'Mobile Number Consultancy', 501, 501, 0, 'phone', 'f', 'Numerology ke hisaab se aapke mobile number par margdarshan.', "Aapke mobile number ka numerology vishleshan, Uttam Gupta ji ke saath.\n- Order karein aur note mein apni janm tithi likhein\n- Hum aapko call karke samay tay karenge\n- Call par vishleshan aur sujhaav milega\n\n$note", ['type' => 'service']],
            [$E . 'Numerology', 'Janm Tithi Consultation', 1100, 1100, 0, 'calendar', '', 'Janm tithi ke ankon se swabhav aur career par margdarshan.', "- Phone call par\n- Order note mein janm tithi zaroor likhein\n\n$note", ['type' => 'service']],
            [$E . 'Numerology', 'Naam Sudhar (Name Correction)', 2100, 2100, 0, 'name', '', 'Naam ki spelling par numerology ke hisaab se sujhaav.', "- Poora naam aur janm tithi order note mein likhein\n- Call par vikalp samjhaye jayenge\n\n$note", ['type' => 'service']],
            [$E . 'Astrology', 'Kundli Consultation', 5100, 5100, 0, 'kundli', '', 'Vistaar se kundli par baat, aapke sawaalon ke saath.', "- Janm tithi, samay aur sthan order note mein likhein\n- Phone call par\n\n$note", ['type' => 'service']],
            ['Digital Downloads/Pooja Guides', 'Nitya Puja Checklist (PDF)', 0, 0, 0, 'ebook', '', 'Roz ki puja aur tyohar ki taiyaari ke liye free checklist.', "Print karke mandir ke paas lagayein.\n- Format: PDF\n- Order ke turant baad My Downloads mein milega", ['type' => 'digital', 'digital_file' => 'digital/nitya-puja-checklist.pdf', 'digital_name' => 'nitya-puja-checklist.pdf']],
        ];
        foreach ($items as $i => $r) {
            [$path, $name, $sell, $reg, $stock, $art, $flags, $short, $long, $more] = $r;
            $attrs = $more['attributes'] ?? [];
            unset($more['attributes']);
            $isPlant = isset($attrs['Botanical name']);
            $id = $prod[$name] = DB::insert('products', $more + [
                'category_id' => $cat[$path], 'name' => $name, 'slug' => unique_slug('products', $name), 'sku' => 'TSS-' . (1001 + $i), 'short_description' => $short, 'description' => seed_html($long), 'regular_price' => $reg, 'selling_price' => $sell, 'low_stock' => 5,
                'attributes' => json_encode($attrs, JSON_UNESCAPED_UNICODE), 'is_plant' => $isPlant ? 1 : 0, 'shipping_info' => $isPlant ? 'Paudhe chune hue PIN codes par hi bheje jaate hain. Milte hi dibba kholein aur paani dein.' : '', 'packaging_note' => $isPlant ? 'Upright box, “This side up” sticker lagayein.' : '',
                'is_featured' => (int)str_contains($flags, 'f'), 'is_bestseller' => (int)str_contains($flags, 'b'), 'is_new' => (int)str_contains($flags, 'n'), 'is_sample' => 1,
            ]);
            DB::insert('product_images', ['product_id' => $id, 'path' => ART . $art . '.svg', 'alt' => $name]);
            if ($stock) { Orders::moveStock($id, null, $stock, 'opening stock'); }
            foreach ($r[10] ?? [] as $j => [$vn, $vs, $vr, $vq]) {
                $vid = DB::insert('product_variants', ['product_id' => $id, 'name' => $vn, 'sku' => 'TSS-' . (1001 + $i) . '-' . ($j + 1), 'regular_price' => $vr, 'selling_price' => $vs, 'sort_order' => $j]);
                Orders::moveStock($id, $vid, $vq, 'opening stock');
            }
        }
    }

    // ---- Pandit categories and pooja services ----------------------------------
    $pc = [];
    foreach (['Griha Pravesh Pandit' => 'home', 'Satyanarayan Katha Pandit' => 'thali', 'Ganesh Pooja Pandit' => 'thali', 'Lakshmi Pooja Pandit' => 'diya', 'Shiv Pooja Pandit' => 'bell', 'Rudrabhishek Pandit' => 'kalash', 'Marriage Pooja Pandit' => 'mandap', 'Engagement Pooja Pandit' => 'mandap', 'Mundan Sanskar Pandit' => 'pandit', 'Naamkaran Sanskar Pandit' => 'name', 'Bhoomi Poojan Pandit' => 'home', 'Vastu Shanti Pandit' => 'home', 'Navgraha Shanti Pandit' => 'yantra', 'Havan Specialist' => 'havan', 'Mahamrityunjaya Jaap' => 'mala', 'Pitru Pooja' => 'bowls', 'Other Hindu Rituals' => 'pandit'] as $name => $art) {
        $pc[$name] = DB::insert('pandit_categories', ['name' => $name, 'slug' => unique_slug('pandit_categories', $name), 'image' => ART . $art . '.svg', 'sort_order' => count($pc) + 1]);
    }
    // name => [category, art, minutes, price, popular, description, samagri, recommended products]
    $sv = [];
    foreach ([
        'Griha Pravesh Pooja' => ['Griha Pravesh Pandit', 'home', 180, 5100, 1, 'Naye ghar mein pravesh se pehle ki puja: Ganesh pujan, kalash sthapana, vastu pujan aur havan.', "Kalash\nNariyal\nAam ke patte\nRoli, haldi, akshat\nMoli\nHavan samagri\nGhee\nPhool aur mala\nPhal aur mithai", ['Griha Pravesh Pooja Kit', 'Tamba Kalash', 'Havan ke liye Ghee (500 ml)', 'Festive Toran']],
        'Satyanarayan Katha' => ['Satyanarayan Katha Pandit', 'thali', 150, 2100, 1, 'Bhagwan Satyanarayan ki puja aur katha, purnima ya kisi bhi shubh avsar par.', "Kele ke patte\nPanchamrit\nTulsi dal\nRoli, akshat, moli\nPhool\nPhal\nPrasad", ['Satyanarayan Pooja Kit', 'Tulsi ka Paudha', 'Natural Dhoop Batti Pack']],
        'Ganesh Pooja' => ['Ganesh Pooja Pandit', 'thali', 90, 1500, 1, 'Kisi bhi naye kaam ki shuruaat ke liye Ganesh pujan.', "Durva\nModak ya laddoo\nLaal phool\nRoli, akshat\nDhoop, diya", ['Sampoorna Puja Thali Set', 'Roli, Haldi aur Akshat Set']],
        'Rudrabhishek' => ['Rudrabhishek Pandit', 'kalash', 120, 3100, 1, 'Shivling ka mantron ke saath abhishek.', "Gangajal\nDoodh, dahi, shahad\nBel patra\nChandan, bhasm\nJaneu\nPhool", ['Rudrabhishek Pooja Kit', 'Gangajal (250 ml)', 'Rudraksha Mala (108 beads)']],
        'Lakshmi Pooja' => ['Lakshmi Pooja Pandit', 'diya', 120, 2100, 1, 'Diwali, Dhanteras ya naye vyapaar ke avsar par Lakshmi pujan.', "Kamal ka phool\nKamal gatta\nDiye\nRoli, akshat, haldi\nMithai\nSikke", ['Diwali Lakshmi Pooja Kit', 'Pital Diya Set (5 pieces)']],
        'Vastu Shanti' => ['Vastu Shanti Pandit', 'home', 180, 5100, 0, 'Ghar ya office ke liye vastu shanti puja aur havan.', "Havan samagri\nGhee\nNavgraha samagri\nKalash\nNariyal\nPhool", ['Havan Samagri', 'Tamba Havan Kund', 'Aam ki Lakdi (1 kg)']],
        'Marriage Ceremony' => ['Marriage Pooja Pandit', 'mandap', 300, 11000, 1, 'Vivah sanskar: Ganesh pujan, kanyadaan, phere aur ashirwad.', "Mandap ki samagri\nHavan samagri aur ghee\nKalash\nKheel\nSindoor\nJaimala\nPhool", ['Havan ke liye Ghee (500 ml)', 'Roli, Haldi aur Akshat Set']],
        'Havan' => ['Havan Specialist', 'havan', 90, 1800, 0, 'Ghar ya karyalay mein shuddhi aur shubhta ke liye havan.', "Havan kund\nHavan samagri\nSamidha\nGhee\nKapoor", ['Tamba Havan Kund', 'Aam ki Lakdi (1 kg)', 'Havan ke liye Ghee (500 ml)', 'Bhimseni Kapoor (50 g)']],
        'Navgraha Shanti' => ['Navgraha Shanti Pandit', 'yantra', 150, 3500, 0, 'Nau grahon ka pujan, jaap aur havan.', "Navgraha samagri\nNau rang ke kapde\nNau anaaj\nGhee\nPhool", ['Havan ke liye Ghee (500 ml)', 'Shri Yantra']],
    ] as $name => [$k, $art, $min, $price, $pop, $desc, $need, $rec]) {
        $id = DB::insert('pooja_services', ['category_id' => $pc[$k], 'name' => $name, 'slug' => unique_slug('pooja_services', $name), 'image' => ART . $art . '.svg', 'description' => seed_html($desc . "\n\nMuhurat aur kul-parampara ke anusaar vidhi mein thoda antar ho sakta hai. Pandit Ji se pehle baat kar lein."), 'duration_minutes' => $min, 'starting_price' => $price, 'required_samagri' => $need, 'is_popular' => $pop, 'sort_order' => count($sv) + 1]);
        $sv[$name] = [$id, $price];
        foreach ($rec as $r) { if (isset($prod[$r])) { DB::insert('service_products', ['service_id' => $id, 'product_id' => $prod[$r]]); } }
    }

    // ---- Demo pandits ------------------------------------------------------------
    $pw = '';
    if ($samples) {
        $pw = 'demo-' . bin2hex(random_bytes(5));
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        foreach ([
            ['Demo Pandit Ramesh Shastri', 'Lucknow', '226001', 18, 'Hindi, Sanskrit', 'Griha Pravesh, Vastu Shanti, Havan', 'Gomti Nagar, Aliganj, Hazratganj, Indira Nagar', ['Griha Pravesh Pooja' => 1, 'Vastu Shanti' => 1, 'Havan' => 1.1, 'Navgraha Shanti' => 1], ['Griha Pravesh Pandit', 'Vastu Shanti Pandit', 'Havan Specialist', 'Navgraha Shanti Pandit']],
            ['Demo Pandit Mohan Mishra', 'Lucknow', '226010', 12, 'Hindi, Awadhi, Sanskrit', 'Satyanarayan Katha, Ganesh aur Lakshmi Pooja', 'Gomti Nagar, Chinhat, Vibhuti Khand', ['Satyanarayan Katha' => 1, 'Ganesh Pooja' => 1, 'Lakshmi Pooja' => 1.2, 'Griha Pravesh Pooja' => 1.1], ['Satyanarayan Katha Pandit', 'Ganesh Pooja Pandit', 'Lakshmi Pooja Pandit']],
            ['Demo Pandit Suresh Tiwari', 'Kanpur', '208001', 22, 'Hindi, English, Sanskrit', 'Rudrabhishek, Shiv Pooja, Mahamrityunjaya Jaap', 'Kanpur Nagar, Kalyanpur, Kidwai Nagar', ['Rudrabhishek' => 1, 'Satyanarayan Katha' => 1.2, 'Havan' => 1], ['Rudrabhishek Pandit', 'Shiv Pooja Pandit', 'Mahamrityunjaya Jaap']],
            ['Demo Pandit Anil Dwivedi', 'Prayagraj', '211001', 15, 'Hindi, Bhojpuri, Sanskrit', 'Vivah, Mundan aur Naamkaran Sanskar', 'Civil Lines, Jhunsi, Naini', ['Marriage Ceremony' => 1, 'Ganesh Pooja' => 1.1, 'Lakshmi Pooja' => 1], ['Marriage Pooja Pandit', 'Engagement Pooja Pandit', 'Mundan Sanskar Pandit', 'Naamkaran Sanskar Pandit']],
        ] as $i => [$name, $city, $pin, $yrs, $lang, $spec, $area, $svc, $cats]) {
            $uid = DB::insert('users', ['role_id' => 3, 'name' => $name, 'email' => 'demo.pandit' . ($i + 1) . '@example.com', 'phone' => '900000000' . ($i + 1), 'password_hash' => $hash]);
            $pid = DB::insert('pandits', ['user_id' => $uid, 'slug' => unique_slug('pandits', $name), 'status' => 'approved', 'is_featured' => 1, 'is_demo' => 1, 'photo' => '', 'address' => 'Sample address', 'city' => $city, 'state' => 'Uttar Pradesh', 'pincode' => $pin, 'languages' => $lang, 'experience_years' => $yrs, 'specialization' => $spec, 'qualification' => 'Sample qualification', 'service_areas' => $area, 'bio' => 'Ye ek demo profile hai. Isse pata chalta hai ki asli Pandit Ji ki profile kaisi dikhegi.']);
            foreach ($svc as $s => $x) { DB::insert('pandit_services', ['pandit_id' => $pid, 'service_id' => $sv[$s][0], 'price' => round($sv[$s][1] * $x)]); }
            foreach ($cats as $k) { DB::insert('pandit_category_map', ['pandit_id' => $pid, 'category_id' => $pc[$k]]); }
            for ($d = 0; $d < 7; $d++) { DB::insert('pandit_availability', ['pandit_id' => $pid, 'weekday' => $d, 'start_time' => '06:00', 'end_time' => $d === 0 ? '13:00' : '19:00']); }
        }
    }

    // ---- Homepage ------------------------------------------------------------------
    foreach ([
        ['Complete Pooja Samagri', 'Diya, thali, kalash, dhoop aur mala. Roz ki puja se bade anushthan tak, sab shuddh aur ek hi jagah.', 'thali', 'Shop Now', 'category/pooja-samagri', 'Explore Products', 'categories', 'maroon'],
        ['Book Experienced Pandit Ji', 'Griha Pravesh, Satyanarayan Katha, havan ya vivah. Pandit Ji aur samay aap chunein.', 'pandit', 'Book Pandit Ji', 'book-pandit', 'Find a Pandit', 'find-pandit', 'cream'],
        ['Festival Special Products', 'Rangoli, toran, diye aur hampers. Har tyohar ki taiyaari yahin se.', 'lantern', 'Shop Now', 'collections/festival', '', '', 'gold'],
        ['Havan Samagri', 'Havan kund, samidha, ghee aur mishran, zaroorat ke hisaab se pack mein.', 'havan', 'Shop Now', 'category/havan-samagri', 'Book Pandit Ji', 'book-pandit', 'maroon'],
        ['Spiritual Gift Hampers', 'Griha-pravesh, shaadi aur Diwali par dil se diya jaane wala uphaar.', 'hamper', 'Explore Products', 'collections/gifts', '', '', 'cream'],
        ['Beautiful Potted Plants', 'Tulsi, money plant aur snake plant. Ghar mein thodi hariyali laayein.', 'moneyplant', 'Shop Now', 'collections/plants', '', '', 'green'],
        ['Birthday & Party Collection', 'Gubbare, banner aur return gifts, khushiyon ke har mauke ke liye.', 'balloons', 'Explore Products', 'collections/party', '', '', 'gold'],
    ] as $i => $b) { DB::insert('banners', ['title' => $b[0], 'subtitle' => $b[1], 'image' => ART . $b[2] . '.svg', 'cta_text' => $b[3], 'cta_link' => $b[4], 'cta2_text' => $b[5], 'cta2_link' => $b[6], 'theme' => $b[7], 'sort_order' => $i + 1]); }
    foreach ([
        ['categories', 'Shop by category', '', null, 12], ['bestsellers', 'Best selling products', '', null, 8], ['featured', 'Featured products', '', null, 8], ['new_arrivals', 'New arrivals', '', null, 8],
        ['category_products', 'Festival special', 'Agle tyohar ki taiyaari abhi se.', $cat['Festival Products'], 4], ['category_products', 'Popular pooja kits', 'Puri samagri, chhapi list ke saath.', $cat['Ready-made Pooja Kits'], 4],
        ['book_pandit', 'Book a Pandit Ji', 'Pooja, Pandit Ji, tareekh aur samay chunein. Charges pehle hi dikh jaate hain.', null, 1], ['poojas', 'Popular poojas', '', null, 6], ['pandits', 'Featured Pandits', '', null, 4],
        ['category_products', 'Plants for your home', '', $cat['Potted Plants & Gardening'], 4], ['category_products', 'Birthday and party', '', $cat['Birthday & Party Products'], 4], ['category_products', 'Spiritual gift collection', '', $cat['Spiritual Gifts'], 4],
        ['reviews', 'What our customers say', '', null, 6], ['why_us', 'Why choose ' . $c['site_name'], '', null, 1], ['founder', 'Meet our founder', '', null, 1], ['newsletter', 'Shubh avsar, seedhe inbox mein', 'Tyohar se pehle samagri ki list aur offers.', null, 1],
    ] as $i => $s) { DB::insert('home_sections', ['type' => $s[0], 'title' => $s[1], 'subtitle' => $s[2], 'category_id' => $s[3], 'item_limit' => $s[4], 'sort_order' => ($i + 1) * 10, 'content' => $s[0] === 'why_us' ? '<ul><li><strong>Shuddhta</strong>Samagri jise hum apne ghar ki puja mein bhi rakhein.</li><li><strong>Bharosa</strong>Saaf daam aur surakshit payment.</li><li><strong>Parampara</strong>Vidhi aur samagri ki sahi jaankari.</li><li><strong>Saralta</strong>Samagri, gifts aur Pandit Ji, sab ek hi jagah.</li><li><strong>Samman</strong>Har parivar aur har sawaal ka aadar.</li></ul>' : null]); }

    // ---- Coupon (off until the admin switches it on), FAQ, pages ---------------------
    DB::insert('coupons', ['code' => 'SHUBH10', 'type' => 'percent', 'value' => 10, 'min_order' => 500, 'max_discount' => 200, 'per_user' => 1, 'status' => 0]);
    foreach ([
        ['Order kitne din mein milega?', 'Order aam taur par 2 working days mein pack hota hai aur uske baad 4 se 8 working days mein pahunchta hai. Tracking number aapke account mein dikhega.'],
        ['Kya meri PIN code par delivery hoti hai?', 'Product page par apna PIN code daalkar check karein. Paudhe kuch jagahon par nahi bheje jaate.'],
        ['Payment kaise kar sakte hain?', 'UPI, debit ya credit card, net banking aur wallet se. Payment gateway ke surakshit page par hota hai.'],
        ['Paise kat gaye par order pending dikh raha hai?', 'Hum bank se apne aap jaanch karte rehte hain aur payment milte hi order confirm ho jaata hai. Dobara payment na karein. Ek ghante baad bhi pending ho to humein call karein.'],
        ['Digital product kahan milega?', 'Payment ke turant baad My Account ke My Downloads mein.'],
        ['Pandit Ji kaise book karein?', 'Book a Pandit par pooja chunein, Pandit Ji chunein, phir tareekh, samay aur pata daalein. Payment ke baad Pandit Ji booking accept karte hain.'],
        ['Samagri kaun laayega?', 'Booking mein aap chun sakte hain: Pandit Ji laayein, aap khud laayein, ya hamari shop se kharidein.'],
        ['Booking ya order cancel kaise karein?', 'My Account mein order ya booking kholein aur cancel karein. Refund ke niyam Refund and Cancellation Policy mein hain.'],
        ['Main Pandit hoon, kaise judun?', 'Become a Pandit partner par form bharein. Jaanch ke baad aapki profile live hoti hai aur bookings aapke dashboard mein aati hain.'],
    ] as $i => [$q, $a]) { DB::insert('faqs', ['question' => $q, 'answer' => $a, 'sort_order' => $i + 1]); }

    $contact = 'Call or WhatsApp ' . $c['phone'] . ' or email ' . $c['email'] . '.';
    $S = $c['site_name'];
    foreach ([
        ['about-us', 'About Us', "$S ek bharosemand online brand hai jo puja ki har zaroorat, dil se diye jaane wale gifts, Pandit Ji ki booking aur numerology-astrology ki sahi salah ek hi jagah deta hai.\n\n## Hamari kahani\n\nPuja ki taiyaari mein samagri ek dukaan se, gifts doosri se aur Pandit Ji ka number kisi rishtedaar se lena padta hai. $S isi bhaag-daud ko saral banane ke liye shuru hua. Aastha ka har saamaan, ek hi jagah.\n\n## Hamara mission\n\nHar ghar tak shuddh puja samagri pahunchana aur har insaan ko saral bhasha mein sahi spiritual margdarshan dena.\n\n## Hamara vision\n\nHar parivar apni parampara ko aasaani se nibha sake, chahe wo kahin bhi rehta ho.\n\n## Humein kyun chunein\n\n- **Shuddhta:** samagri jise hum apne ghar ki puja mein bhi rakhein\n- **Bharosa:** saaf daam aur surakshit payment\n- **Parampara:** vidhi aur samagri ki sahi jaankari\n- **Saralta:** samagri, gifts, Pandit Ji aur consultancy ek hi jagah\n- **Samman:** har parivar aur har sawaal ka aadar", 'Puja samagri, spiritual gifts, Pandit booking aur expert consultancy. Jaaniye hamari kahani.'],
        ['terms-conditions', 'Terms and Conditions', "These terms apply when you use this website, buy from $S or book a Pandit through it. By placing an order or booking you agree to them.\n\n## Your account\n\n- Give correct details and keep your password private. You are responsible for orders and bookings placed from your account.\n- You must be 18 or older to buy or book, or use the site with a parent or guardian.\n- We may block an account used for fraud, abuse or resale of our digital files.\n\n## Products and prices\n\n- Prices are in Indian Rupees (INR). Shipping and taxes, if any, are shown at checkout before you pay.\n- Handmade and natural items such as rudraksha, crystals, plants and brassware can differ slightly from the photo in colour, size or texture.\n- If a product is listed with a clear error in price or description, we may cancel the order and refund you in full.\n\n## Orders and payment\n\n- Your order is confirmed once payment is verified. Payments are processed by our payment gateway partner. We do not see or store your card, UPI PIN or net banking details.\n- Unpaid orders are cancelled automatically and the items go back on sale.\n- If money is deducted but your order still shows as pending, please do not pay again. Contact us with your order number.\n\n## Digital products\n\n- You buy a personal licence. Please do not share, resell, copy or upload the files anywhere.\n- Files are available in your account under My Downloads after payment.\n\n## Pandit bookings\n\n- Pandits on this website are independent professionals. We check their profile before listing it and handle the booking and payment.\n- A booking is a request until the Pandit accepts it. If the Pandit is not available we will arrange another Pandit or a new time with your consent, or refund you in full.\n- Please provide a safe place for the pooja and the samagri agreed in the booking. Anything beyond the listed service should be agreed with the Pandit in advance.\n- Rituals are religious services. We make no promise about their results.\n\n## Consultations\n\n- We will contact you on your registered number to fix a time. Please share correct birth details.\n- Consultations are guidance based on traditional numerology, astrology and Vastu. Please read our Disclaimer.\n\n## Pandit partners\n\n- Partners must give true details, keep their timings up to date and honour accepted bookings.\n- A commission shown in the partner dashboard is deducted from each completed booking. Payouts are made to the bank or UPI details in the partner profile.\n\n## Content and trademarks\n\nThe logo, photos, text and files on this site belong to $S and may not be used without written permission.\n\n## Liability\n\nTo the extent the law allows, our liability for any order or booking is limited to the amount you paid for it. Nothing here limits your rights under the Consumer Protection Act, 2019.\n\n## Law\n\nThese terms are governed by the laws of India, and the courts at our place of business have jurisdiction.\n\n## Contact\n\n$contact", 'Terms for shopping, digital products, consultations and Pandit bookings.'],
        ['privacy-policy', 'Privacy Policy', "This policy explains what information $S collects, why, and the choices you have.\n\n## What we collect\n\n- **Account and order details:** name, email, phone number, delivery or ceremony address, and what you ordered or booked.\n- **Consultation details:** birth date, time, place or names you choose to share.\n- **Pandit partner details:** profile, photo, verification documents and payout details. Payout details are stored encrypted, and documents are visible only to our team.\n- **Messages:** what you send us through the website, phone or WhatsApp.\n- **Technical data:** your IP address, used to prevent repeated failed logins and abuse.\n\nWe never receive or store your full card number, CVV, UPI PIN or bank password. The payment gateway collects payment details directly.\n\n## How we use it\n\n- To deliver your order, downloads, bookings and consultations\n- To send order and booking updates and answer your questions\n- To keep accounts, meet tax and legal duties, and prevent fraud\n\n## Who we share it with\n\n- **Payment gateways** (Cashfree Payments or Razorpay) to process payments and refunds\n- **Courier partners** to deliver your parcel\n- **The Pandit you book**, who gets your name, phone number, address and instructions after accepting\n- **Our hosting, database (Supabase), email and messaging providers** to run this website. Some of them may store data outside India\n- **Authorities** when the law requires it\n\nWe do not sell your personal information.\n\n## Cookies\n\nWe use one essential cookie to keep you signed in and remember your cart. Your chosen rashi is remembered only in your own browser. The payment gateway may set its own cookies on the payment screen.\n\n## How long we keep it\n\nOrder and booking records are kept for as long as tax law requires. Other account details are kept until you ask us to delete them.\n\n## Your choices\n\nYou can see and correct your details in My Account. To ask for a copy, a correction or deletion of your data, or to withdraw consent under the Digital Personal Data Protection Act, 2023, contact us.\n\n## Children\n\nThis website is not meant for children under 18 to use on their own.\n\n## Grievance contact\n\nUttam Gupta, $S. $contact", 'What we collect, why, who sees it and the choices you have.'],
        ['refund-cancellation-policy', 'Refund and Cancellation Policy', "## Cancelling a product order\n\nYou can cancel an order yourself in My Account until it is packed. A paid order that is cancelled is refunded in full.\n\n## Returns and replacement\n\n- If an item arrives damaged, defective or wrong, contact us within 7 days of delivery with your order number and photos. We will replace it or refund you.\n- For live plants, please send photos within 24 hours of delivery.\n- Opened dhoop, food items such as ghee, and personalised items cannot be returned unless they arrive damaged.\n\n## Pandit bookings\n\n- Cancelled more than 24 hours before the pooja: full refund.\n- Cancelled within 24 hours of the pooja: we may keep up to 50% to cover the Pandit's reserved time.\n- If the Pandit cannot come and you do not want another Pandit or date: full refund.\n- A completed pooja cannot be refunded. If something went wrong, please tell us within 48 hours.\n\n## Digital downloads and consultations\n\n- Digital files cannot be returned once downloaded. If a file is faulty, we will send a working copy or refund you.\n- A consultation can be cancelled for a full refund up to 24 hours before its time. One that has already taken place cannot be refunded.\n\n## Refund time\n\nWe review refund requests within 2 working days. Approved refunds go back to your original payment method, usually within 5 to 7 working days.\n\n## Contact\n\n$contact", 'How to cancel, return and get a refund for products, bookings and consultations.'],
        ['shipping-delivery-policy', 'Shipping and Delivery Policy', "## Where we deliver\n\nWe ship across India. Enter your PIN code on a product page to check delivery. Some areas may be excluded, especially for live plants.\n\n## Delivery time\n\nOrders are usually packed within 2 working days and delivered in 4 to 8 working days after that. Festival seasons and remote areas can take longer.\n\n## Charges\n\nShipping depends on the weight, the PIN code and the order value. The exact charge is shown at checkout before you pay.\n\n## Live plants\n\nPlants are packed upright with moist soil and carry an extra charge. Please open the box as soon as it arrives, water the plant and keep it in shade for two days.\n\n## Tracking\n\nWhen your parcel is sent, the courier and tracking number appear in your order under My Account and on the Track Order page.\n\n## Digital products\n\nNothing is shipped. Files appear in My Downloads after payment.\n\n## Damaged or missing parcel\n\nIf the box looks open or damaged, please take photos before accepting it and contact us the same day.\n\n## Contact\n\n$contact", 'Delivery areas, time, charges, live plants and tracking.'],
        ['disclaimer', 'Disclaimer', "Please read this before buying a spiritual product, booking a pooja or booking a consultation.\n\n## Margdarshan, not a guarantee\n\nNumerology, astrology, Vastu, panchang, rashifal and religious rituals are matters of tradition and belief. We offer guidance and services only. We do not promise any particular result, and experiences differ from person to person.\n\n## Not professional advice\n\nNothing on this website, in a pooja or in a consultation replaces advice from a qualified doctor, lawyer, financial adviser or mental health professional. Please do not stop any treatment or make a major financial or legal decision only on the basis of our guidance.\n\n## Spiritual products\n\nRudraksha, yantra, crystals, bracelets and similar items are sold for devotional, decorative and gifting purposes. Any meanings we mention come from tradition and are not scientific or medical claims.\n\n## Pandits\n\nPandits listed here are independent. Views and advice they share are their own.\n\n## Daily panchang and rashifal\n\nThe panchang is calculated automatically for Lucknow, and timings can differ by a few minutes from printed panchangs or in other cities. For an important muhurat, please confirm with your Pandit Ji. The rashifal is general and based only on the Moon's transit.\n\n## Photos\n\nProduct photos and illustrations are for reference. Actual items can vary slightly.\n\n## Your decision\n\nYou are free to accept or ignore any guidance, and you remain responsible for the choices you make.\n\n## Contact\n\n$contact", 'Our guidance, rituals and spiritual products come from tradition and carry no promise of results.'],
    ] as [$slug, $title, $body, $meta]) { DB::insert('pages', ['slug' => $slug, 'title' => $title, 'body' => seed_html($body), 'meta_description' => $meta]); }
    return $pw;
}
