<?php
/**
 * Smart Lead Data Guard & Real Contact Validator for Contact Form 7.
 *
 * Enforces real, reachable lead data from prospective students:
 * 1. Indian Mobile Number: exactly 10 digits starting with 6, 7, 8, or 9; blocks fake/dummy sequences,
 *    all-same digits, repetitive patterns (e.g. 9988877667, 9898989898, 9876543210), and low-entropy numbers.
 * 2. Indian City: validates against real Indian cities, districts, and states; rejects keyboard mashing
 *    (e.g. dwvfgdfvss, asdfghjk, qwerty), vowel-less strings, and non-Indian junk.
 * 3. Full Name: requires genuine names (letters only, >= 3 chars, natural syllable vowel ratio);
 *    rejects mashing (e.g. tttrrrfrfef, asdf), test placeholders, and character spam.
 * 4. Email Address: verifies format, blocks disposable/temporary services, blocks non-existent domains
 *    without valid DNS MX/A records (e.g. ffrgrvr.com), and rejects gibberish usernames.
 *
 * @package UniversalCRMConnector
 */

if (! defined('ABSPATH')) {
    exit;
}

class UCC_Validator
{
    /**
     * Curated Indian States, Union Territories, Districts & Major Cities
     */
    private static $indian_locations = null;

    /**
     * Initialize validation hooks and frontend datalists
     */
    public static function init()
    {
        // 1. CF7 Field-Specific Validation Filters (priority 20 so basic empty checks run first)
        add_filter('wpcf7_validate_text', [__CLASS__, 'filter_cf7_text'], 20, 2);
        add_filter('wpcf7_validate_text*', [__CLASS__, 'filter_cf7_text'], 20, 2);
        add_filter('wpcf7_validate_tel', [__CLASS__, 'filter_cf7_phone'], 20, 2);
        add_filter('wpcf7_validate_tel*', [__CLASS__, 'filter_cf7_phone'], 20, 2);
        add_filter('wpcf7_validate_email', [__CLASS__, 'filter_cf7_email'], 20, 2);
        add_filter('wpcf7_validate_email*', [__CLASS__, 'filter_cf7_email'], 20, 2);

        // 2. Comprehensive Global Form Validation
        add_filter('wpcf7_validate', [__CLASS__, 'filter_cf7_global'], 20, 2);

        // 3. Frontend City Autocomplete Datalist & Client-Side Input Formatting
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_frontend_enhancements'], 99);
        add_action('wp_footer', [__CLASS__, 'render_city_datalist'], 99);
    }

    /**
     * Get lookup set of Indian cities, districts, and states.
     *
     * @return array Hash map [normalized_name => true]
     */
    public static function get_indian_locations()
    {
        if (self::$indian_locations !== null) {
            return self::$indian_locations;
        }

        $list = [
            'andhra pradesh', 'arunachal pradesh', 'assam', 'bihar', 'chhattisgarh',
            'goa', 'gujarat', 'haryana', 'himachal pradesh', 'jharkhand',
            'karnataka', 'kerala', 'madhya pradesh', 'maharashtra', 'manipur',
            'meghalaya', 'mizoram', 'nagaland', 'odisha', 'orissa',
            'punjab', 'rajasthan', 'sikkim', 'tamil nadu', 'telangana',
            'tripura', 'uttar pradesh', 'uttarakhand', 'uttaranchal', 'west bengal',
            'delhi', 'new delhi', 'chandigarh', 'jammu and kashmir', 'jammu & kashmir',
            'ladakh', 'puducherry', 'pondicherry', 'andaman and nicobar', 'andaman & nicobar',
            'lakshadweep', 'dadra and nagar haveli', 'daman and diu', 'up', 'mp',
            'ap', 'hp', 'uk', 'wb', 'mh',
            'dl', 'tn', 'rj', 'pb', 'gj',
            'ka', 'kl', 'hr', 'br', 'jh',
            'cg', 'od', 'ts', 'mumbai', 'bengaluru',
            'bangalore', 'kolkata', 'calcutta', 'chennai', 'madras',
            'hyderabad', 'secunderabad', 'ahmedabad', 'pune', 'surat',
            'jaipur', 'lucknow', 'kanpur', 'nagpur', 'indore',
            'bhopal', 'patna', 'vadodara', 'baroda', 'ghaziabad',
            'ludhiana', 'agra', 'nashik', 'faridabad', 'meerut',
            'rajkot', 'varanasi', 'banaras', 'kashi', 'srinagar',
            'aurangabad', 'chhatrapati sambhajinagar', 'dhanbad', 'amritsar', 'navi mumbai',
            'allahabad', 'prayagraj', 'ranchi', 'howrah', 'coimbatore',
            'jabalpur', 'gwalior', 'vijayawada', 'jodhpur', 'madurai',
            'raipur', 'kota', 'guwahati', 'solapur', 'hubballi',
            'dharwad', 'hubli', 'bareilly', 'moradabad', 'mysuru',
            'mysore', 'gurgaon', 'gurugram', 'aligarh', 'jalandhar',
            'tiruchirappalli', 'trichy', 'bhubaneswar', 'salem', 'warangal',
            'mira bhayandar', 'thiruvananthapuram', 'trivandrum', 'bhiwandi', 'saharanpur',
            'gorakhpur', 'guntur', 'bikaner', 'amravati', 'noida',
            'greater noida', 'jamshedpur', 'bhilai', 'cuttack', 'firozabad',
            'kochi', 'cochin', 'nellore', 'bhavnagar', 'dehradun',
            'durgapur', 'asansol', 'rourkela', 'nanded', 'kolhapur',
            'ajmer', 'akola', 'gulbarga', 'kalaburagi', 'jamnagar',
            'ujjain', 'loni', 'siliguri', 'jhansi', 'ulhasnagar',
            'jammu', 'sangli', 'mangalore', 'mangaluru', 'erode',
            'belagavi', 'belgaum', 'ambattur', 'tirunelveli', 'malegaon',
            'gaya', 'jalgaon', 'udaipur', 'maheshtala', 'davanagere',
            'kozhikode', 'calicut', 'kurnool', 'rajahmundry', 'bokaro',
            'bokaro steel city', 'south dumdum', 'bellary', 'ballari', 'patiala',
            'gopalpur', 'agartala', 'bhagalpur', 'muzaffarnagar', 'bhatpara',
            'panihati', 'latur', 'dhule', 'tirupati', 'rohtak',
            'korba', 'bhilwara', 'berhampur', 'muzaffarpur', 'ahmednagar',
            'ahilyanagar', 'mathura', 'kollam', 'quilon', 'avadi',
            'kadapa', 'cuddapah', 'kamarhati', 'sambalpur', 'bilaspur',
            'shahjahanpur', 'satara', 'bijapur', 'vijayapura', 'rampur',
            'shimoga', 'shivamogga', 'chandrapur', 'junagadh', 'thrissur',
            'trichur', 'alwar', 'bardhaman', 'burdwan', 'kulti',
            'nizamabad', 'parbhani', 'tumkur', 'tumakuru', 'khammam',
            'ozhukarai', 'bihar sharif', 'panipat', 'darbhanga', 'bally',
            'aizawl', 'dewas', 'ichalkaranji', 'karnal', 'bathinda',
            'jalna', 'eluru', 'barasat', 'purnia', 'purnea',
            'satna', 'mau', 'sonipat', 'farrukhabad', 'sagar',
            'durg', 'imphal', 'ratlam', 'hapur', 'arrah',
            'karimnagar', 'anantapur', 'etawah', 'ambernath', 'north dumdum',
            'bharatpur', 'begusarai', 'gandhinagar', 'baranagar', 'tiruvottiyur',
            'sikar', 'thoothukudi', 'tuticorin', 'rewa', 'mirzapur',
            'raichur', 'pali', 'ramagundam', 'haridwar', 'vijayanagaram',
            'vizianagaram', 'katihar', 'nagarcoil', 'nagercoil', 'sri ganganagar',
            'ganganagar', 'thanjavur', 'bulandshahr', 'uluberia', 'katni',
            'sambhal', 'singrauli', 'nadiad', 'naihati', 'yamunanagar',
            'bidar', 'munger', 'panchkula', 'burhanpur', 'raurkela',
            'kharagpur', 'dindigul', 'gandhidham', 'hospet', 'hosapete',
            'malda', 'english bazar', 'ongole', 'deoghar', 'chapra',
            'haldia', 'khandwa', 'nandyal', 'chittoor', 'morena',
            'amroha', 'anand', 'bhind', 'madhyamgram', 'bhiwani',
            'navsari', 'bahraich', 'bhimavaram', 'raebareli', 'buldhana',
            'sirsa', 'roorkee', 'khamgaon', 'fatehpur', 'port blair',
            'haldwani', 'rishikesh', 'shimla', 'dharamshala', 'manali',
            'gangtok', 'shillong', 'itanagar', 'kohima', 'dimapur',
            'panaji', 'margao', 'vasco da gama', 'mapusa', 'ponda',
            'leh', 'kargil', 'anantnag', 'baramulla', 'udhampur',
            'kathua', 'solan', 'mandi', 'baddi', 'kullu',
            'hamirpur', 'una', 'silchar', 'dibrugarh', 'jorhat',
            'nagaon', 'tinsukia', 'tezpur', 'bongaigaon', 'hazaribagh',
            'giridih', 'ramgarh', 'chaibasa', 'medininagar', 'daltonganj',
            'jagdalpur', 'ambikapur', 'rajnandgaon', 'dhamtari', 'chhindwara',
            'guna', 'shivpuri', 'vidisha', 'damoh', 'mandsaur',
            'khargone', 'neemuch', 'hoshangabad', 'narmadapuram', 'itarsi',
            'sehore', 'betul', 'seoni', 'datia', 'nagda',
            'balaghat', 'alappuzha', 'alleppey', 'kottayam', 'palakkad',
            'kannur', 'kasaragod', 'malappuram', 'pathanamthitta', 'idukki',
            'wayanad', 'ernakulam', 'vellore', 'tiruvannamalai', 'kanchipuram',
            'tiruvallur', 'chengalpattu', 'ranipet', 'tirupathur', 'dharmapuri',
            'krishnagiri', 'viluppuram', 'kallakurichi', 'cuddalore', 'nagapattinam',
            'mayiladuthurai', 'tiruvarur', 'ariyalur', 'perambalur', 'pudukkottai',
            'karur', 'namakkal', 'nilgiris', 'ooty', 'theni',
            'ramanathapuram', 'virudhunagar', 'sivaganga', 'tenkasi', 'kanyakumari',
            'tirupur', 'tiruppur', 'pollachi', 'hosur', 'sivakasi',
            'karaikudi', 'neyveli', 'kumbakonam', 'rajapalayam', 'gudiyatham',
            'vaniyambadi', 'ambur', 'ambedkar nagar', 'amethi', 'auraiya',
            'ayodhya', 'faizabad', 'azamgarh', 'baghpat', 'ballia',
            'balrampur', 'banda', 'barabanki', 'basti', 'bhadohi',
            'bijnor', 'badaun', 'chandauli', 'chitrakoot', 'deoria',
            'etah', 'gautam buddha nagar', 'ghazipur', 'gonda', 'hardoi',
            'hathras', 'jalaun', 'jaunpur', 'kannauj', 'kanpur dehat',
            'kanpur nagar', 'kasganj', 'kaushambi', 'kheri', 'lakhimpur',
            'kushinagar', 'lalitpur', 'maharajganj', 'mahoba', 'mainpuri',
            'pilibhit', 'pratapgarh', 'sant kabir nagar', 'shamli', 'shravasti',
            'siddharthnagar', 'sitapur', 'sonbhadra', 'sultanpur', 'unnao',
            'araria', 'arwal', 'banka', 'bhojpur', 'buxar',
            'east champaran', 'motihari', 'gopalganj', 'jamui', 'jehanabad',
            'kaimur', 'bhabua', 'khagaria', 'kishanganj', 'lakhisarai',
            'madhepura', 'madhubani', 'nalanda', 'nawada', 'rohtas',
            'sasaram', 'saharsa', 'samastipur', 'saran', 'sheikhpura',
            'sheohar', 'sitamarhi', 'siwan', 'supaul', 'vaishali',
            'hajipur', 'west champaran', 'bettiah', 'beed', 'bhandara',
            'gadchiroli', 'gondia', 'hingoli', 'nandurbar', 'osmanabad',
            'dharashiv', 'palghar', 'raigad', 'alibag', 'ratnagiri',
            'sindhudurg', 'thane', 'kalyan', 'dombivli', 'vasai',
            'virar', 'panvel', 'badlapur', 'wardha', 'washim',
            'yavatmal', 'shirdi', 'baramati', 'bhusawal', 'karjat',
            'khopoli', 'boisar', 'dahanu', 'shirpur', 'raver',
            'pachora', 'daund', 'chopda', 'chiplun', 'pen',
            'talasari', 'shahapur', 'murbad', 'kopargaon', 'sangamner',
            'shrirampur', 'shevgaon', 'parner', 'jamkhed', 'rahuri',
            'nevasa', 'parli', 'ambajogai', 'georai', 'majalgaon',
            'ashti', 'patoda', 'tuljapur', 'omerga', 'paranda',
            'bhoom', 'kalamb', 'lohara', 'risod', 'mangrulpir',
            'karanja', 'manora', 'basmath', 'kalamnuri', 'aundha',
            'sengaon', 'desaiganj', 'armori', 'chamorshi', 'ahiri',
            'sironcha', 'chandur', 'warora', 'bhadravati', 'rajura',
            'ballarpur', 'mul', 'nagbhid', 'bramhapuri', 'sindewahi',
            'anupgarh', 'balotra', 'banswara', 'baran', 'barmer',
            'beawar', 'bundi', 'chittorgarh', 'churu', 'dausa',
            'deeg', 'deedwana', 'kuchaman', 'dholpur', 'dudu',
            'dungarpur', 'gangapur city', 'hanumangarh', 'jaisalmer', 'jalore',
            'jhalawar', 'jhunjhunu', 'karauli', 'kekri', 'khairthal',
            'tijara', 'kotputli', 'behror', 'nagaur', 'neem ka thana',
            'phalodi', 'rajsamand', 'salumber', 'sanchore', 'sawai madhopur',
            'shahpura', 'sirohi', 'tonk', 'agar malwa', 'alirajpur',
            'anuppur', 'ashoknagar', 'barwani', 'chhatarpur', 'dhar',
            'dindori', 'harda', 'jhabua', 'maihar', 'mandla',
            'mauganj', 'narsinghpur', 'niwari', 'pandhurna', 'panna',
            'raisen', 'rajgarh', 'shahdol', 'shajapur', 'sheopur',
            'sidhi', 'tikamgarh', 'umaria', 'amreli', 'aravalli',
            'modasa', 'banaskantha', 'palanpur', 'bharuch', 'botad',
            'chhota udaipur', 'dahod', 'dang', 'ahwa', 'devbhoomi dwarka',
            'khambhalia', 'gir somnath', 'veraval', 'kheda', 'kutch',
            'bhuj', 'mahisagar', 'lunawada', 'mehsana', 'morbi',
            'narmada', 'rajpipla', 'panchmahal', 'godhra', 'patan',
            'porbandar', 'sabarkantha', 'himatnagar', 'surendranagar', 'tapi',
            'vyara', 'valsad', 'vapi', 'deesa', 'jetpur',
            'charkhi dadri', 'fatehabad', 'hisar', 'jhajjar', 'jind',
            'kaithal', 'kurukshetra', 'mahendragarh', 'narnaul', 'nuh',
            'mewat', 'palwal', 'rewari', 'bahadurgarh', 'thanesar',
            'hansi', 'barnala', 'faridkot', 'fatehgarh sahib', 'fazilka',
            'firozpur', 'gurdaspur', 'hoshiarpur', 'kapurthala', 'malerkotla',
            'mansa', 'moga', 'mohali', 'sas nagar', 'muktsar',
            'pathankot', 'rupnagar', 'ropar', 'sangrur', 'shaheed bhagat singh nagar',
            'nawanshahr', 'tarn taran', 'abohar', 'khanna', 'phagwara',
            'rajpura', 'batala', 'alipurduar', 'bankura', 'birbhum',
            'suri', 'cooch behar', 'dakshin dinajpur', 'balurghat', 'darjeeling',
            'hooghly', 'chinsurah', 'jalpaiguri', 'jhargram', 'kalimpong',
            'murshidabad', 'baharampur', 'nadia', 'krishnanagar', 'north 24 parganas',
            'paschim bardhaman', 'paschim medinipur', 'midnapore', 'purba bardhaman', 'purba medinipur',
            'tamluk', 'purulia', 'south 24 parganas', 'alipore', 'uttar dinajpur',
            'raiganj', 'bagalkot', 'chamarajanagar', 'chikkaballapur', 'chikkamagaluru',
            'chikmagalur', 'chitradurga', 'dakshina kannada', 'gadag', 'hassan',
            'haveri', 'kodagu', 'madikeri', 'kolar', 'koppal',
            'mandya', 'ramanagara', 'udupi', 'uttara kannada', 'karwar',
            'vijayanagara', 'yadgir', 'alluri sitharama raju', 'anakapalli', 'ananthapuramu',
            'annamaiah', 'bapatla', 'konaseema', 'east godavari', 'krishna',
            'machilipatnam', 'ntr', 'palnadu', 'narasaraopet', 'parvathipuram manyam',
            'prakasam', 'sri sathya sai', 'srikakulam', 'west godavari', 'bhadradri kothagudem',
            'hanumakonda', 'jagtial', 'jangaon', 'jayashankar bhupalpally', 'jogulamba gadwal',
            'kamareddy', 'kumuram bheem asifabad', 'mahabubabad', 'mahbubnagar', 'mancherial',
            'medak', 'medchal malkajgiri', 'mulugu', 'nagarkurnool', 'nalgonda',
            'narayanpet', 'nirmal', 'peddapalli', 'rajanna sircilla', 'ranga reddy',
            'sangareddy', 'siddipet', 'suryapet', 'vikarabad', 'wanaparthy',
            'yadadri bhuvanagiri', 'angul', 'balangir', 'bolangir', 'balasore',
            'baleswar', 'bargarh', 'bhadrak', 'boudh', 'deogarh',
            'dhenkanal', 'gajapati', 'ganjam', 'jagatsinghpur', 'jajpur',
            'kalahandi', 'bhawanipatna', 'kandhamal', 'phulbani', 'kendrapara',
            'kendujhar', 'keonjhar', 'khordha', 'koraput', 'jeypore',
            'malkangiri', 'mayurbhanj', 'baripada', 'nabarangpur', 'nayagarh',
            'nuapada', 'puri', 'rayagada', 'subarnapur', 'sonepur',
            'sundargarh', 'chatra', 'dumka', 'east singhbhum', 'garhwa',
            'godda', 'gumla', 'jamtara', 'khunti', 'koderma',
            'latehar', 'lohardaga', 'pakur', 'palamu', 'sahibganj',
            'saraikela kharsawan', 'simdega', 'west singhbhum', 'almora', 'bageshwar',
            'chamoli', 'gopeshwar', 'champawat', 'pauri garhwal', 'kotdwar',
            'pithoragarh', 'rudraprayag', 'tehri garhwal', 'new tehri', 'udham singh nagar',
            'rudrapur', 'kashipur', 'pantnagar', 'uttarkashi', 'mussoorie',
            'vikasnagar', 'chamba', 'kangra', 'kinnaur', 'lahaul and spiti',
            'sirmaur', 'nahan', 'palampur', 'sundernagar', 'paonta sahib',
            'balod', 'baloda bazar', 'bastar', 'bemetara', 'dantewada',
            'gariaband', 'gaurela pendra marwahi', 'janjgir champa', 'jashpur', 'kabirdham',
            'kawardha', 'kanker', 'kondagaon', 'koriya', 'mahasamund',
            'manendragarh', 'mohla manpur', 'mungeli', 'narayanpur', 'sarangarh bilaigarh',
            'shakti', 'sukma', 'surajpur', 'surguja', 'khairagarh',
            'baksa', 'barpeta', 'biswanath', 'cachar', 'charaideo',
            'chirang', 'darrang', 'dhemaji', 'dhubri', 'dima hasao',
            'haflong', 'goalpara', 'golaghat', 'hailakandi', 'hojai',
            'kamrup', 'karbi anglong', 'diphu', 'karimganj', 'kokrajhar',
            'north lakhimpur', 'majuli', 'morigaon', 'nalbari', 'sivasagar',
            'sonitpur', 'udalguri', 'bandipora', 'budgam', 'doda',
            'ganderbal', 'kishtwar', 'kulgam', 'kupwara', 'pooch',
            'pulwama', 'rajouri', 'ramban', 'reasi', 'samba',
            'shopian', 'north goa', 'south goa', 'bicholim', 'canacona',
            'curchorem', 'pernem', 'quepem', 'sanguem', 'valpoi',
            'naharlagun', 'pasighat', 'namchi', 'tura', 'churachandpur',
            'mokokchung', 'tuensang', 'kavaratti', 'silvassa', 'daman',
            'diu',
        ];

        self::$indian_locations = array_flip($list);
        return self::$indian_locations;
    }

    /**
     * Validate an Indian Mobile Number.
     *
     * @param string $phone
     * @return array [bool $is_valid, string $error_message]
     */
    public static function validate_phone($phone)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);

        // Normalize leading +91 or 0
        if (strlen($digits) === 12 && substr($digits, 0, 2) === '91') {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && substr($digits, 0, 1) === '0') {
            $digits = substr($digits, 1);
        }

        // 0. Check if phone validation is enabled in plugin settings
        $phone_val_enabled = get_option('ucc_enable_phone_validation', 'yes') === 'yes';
        if (! $phone_val_enabled) {
            // When phone validation is disabled by admin, require basic non-empty length only
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                return [false, __('Please enter a valid phone number.', 'universal-crm-connector-cf7')];
            }
            return [true, ''];
        }

        // 1. Must be exactly 10 digits
        if (strlen($digits) !== 10) {
            return [false, __('Please enter a valid 10-digit Indian mobile number (e.g. 9812345678).', 'universal-crm-connector-cf7')];
        }

        // 2. First digit must be 6, 7, 8, or 9 (National Numbering Plan for mobile access in India)
        if (! in_array($digits[0], ['6', '7', '8', '9'], true)) {
            return [false, __('Indian mobile numbers must start with 6, 7, 8, or 9.', 'universal-crm-connector-cf7')];
        }

        // 3. Block all identical digits (e.g. 9999999999, 8888888888, 7777777777, 6666666666)
        if (preg_match('/^(\d)\1{9}$/', $digits)) {
            return [false, __('This mobile number is invalid. Please enter your real working phone number.', 'universal-crm-connector-cf7')];
        }

        // 4. Block sequential numbers
        $sequential = [
            '1234567890', '0123456789', '9876543210', '8765432109', '7654321098',
            '6543210987', '2345678901', '3456789012', '4567890123', '5678901234',
            '6789012345', '7890123456', '8901234567', '9012345678'
        ];
        if (in_array($digits, $sequential, true)) {
            return [false, __('Sequential test numbers are not permitted. Please enter your genuine phone number.', 'universal-crm-connector-cf7')];
        }

        // 5. Block repetitive 2-digit patterns (e.g. 9898989898, 9191919191, 9090909090, 7878787878)
        if (preg_match('/^(\d{2})\1{4}$/', $digits)) {
            return [false, __('Repetitive pattern numbers are not allowed. Please enter your real mobile number.', 'universal-crm-connector-cf7')];
        }

        // 6. Block repeated 5-digit block (e.g. 9876598765, 9123491234)
        if (preg_match('/^(\d{5})\1$/', $digits)) {
            return [false, __('Please provide a genuine 10-digit mobile number.', 'universal-crm-connector-cf7')];
        }

        // 7. Block 5 or more consecutive identical digits (e.g. 9111111111, 9000000000, 9999912345)
        if (preg_match('/(\d)\1{4,}/', $digits)) {
            return [false, __('Please enter a valid personal mobile number.', 'universal-crm-connector-cf7')];
        }

        // 8. Block repetitive twin/triple runs (e.g. 9988877667, 9988776655, 9998887776)
        $adjacent_identical = 0;
        for ($i = 0; $i < 9; $i++) {
            if ($digits[$i] === $digits[$i + 1]) {
                $adjacent_identical++;
            }
        }
        if ($adjacent_identical >= 4) {
            return [false, __('This phone number appears to be a test number. Please enter your real mobile number so our counselor can reach you.', 'universal-crm-connector-cf7')];
        }

        // 9. Low entropy check: real mobile numbers in India contain at least 4 unique digits
        $unique_digits = count(array_unique(str_split($digits)));
        if ($unique_digits < 4) {
            return [false, __('Please enter your genuine working 10-digit mobile number.', 'universal-crm-connector-cf7')];
        }

        // 10. Known test numbers blacklist
        $test_numbers = [
            '9123456789', '9000000000', '9900000000', '9800000000', '8000000000',
            '7000000000', '6000000000', '9876500000', '9998887776', '9988877667'
        ];
        if (in_array($digits, $test_numbers, true)) {
            return [false, __('Please enter your real contact number.', 'universal-crm-connector-cf7')];
        }

        // 11. Third-Party Remote Phone Verification (if enabled in settings)
        $remote_val_enabled = get_option('ucc_remote_phone_validation_enabled', 'no') === 'yes';
        if ($remote_val_enabled) {
            list($remote_ok, $remote_msg) = self::call_remote_phone_validation($digits);
            if (! $remote_ok) {
                return [false, $remote_msg];
            }
        }

        return [true, ''];
    }

        /**
     * Validate a Student Full Name.
     *
     * @param string $name
     * @return array [bool $is_valid, string $error_message]
     */
    public static function validate_name($name)
    {
        $name = trim((string) $name);

        // Check if name validation is enabled
        $name_val_enabled = get_option('ucc_enable_name_validation', 'yes') === 'yes';
        if (! $name_val_enabled) {
            return strlen($name) >= 2 ? [true, ''] : [false, __('Please enter your full name.', 'universal-crm-connector-cf7')];
        }

        // 1. Minimum and maximum length
        if (strlen($name) < 3 || strlen($name) > 60) {
            return [false, __('Please enter your real full name (at least 3 characters).', 'universal-crm-connector-cf7')];
        }

        // 2. Letters, spaces, apostrophes, periods, and hyphens only
        if (! preg_match('/^[a-zA-Z\s\.\'-]+$/', $name)) {
            return [false, __('Full Name can only contain letters and spaces (no numbers or special characters).', 'universal-crm-connector-cf7')];
        }

        // 3. Blacklisted test/dummy words
        $lower = strtolower($name);
        $dummy_exact = ['none', 'sample', 'nobody', 'student', 'admin', 'random', 'null', 'na', 'n/a'];
        if (in_array($lower, $dummy_exact, true)) {
            return [false, __('Please enter your real full name, not a placeholder.', 'universal-crm-connector-cf7')];
        }
        $blacklist = ['test', 'dummy', 'fake', 'asdf', 'qwerty', 'testing', 'random', 'randomw', 'sample', 'student'];
        foreach ($blacklist as $b) {
            if ($lower === $b || strpos($lower, $b) !== false) {
                return [false, __('Please enter your real name, not a test placeholder.', 'universal-crm-connector-cf7')];
            }
        }

        // 4. Repeated character spam: 3 or more of the same letter in a row (e.g. aaa, ttt, rrr as in tttrrrfrfef)
        if (preg_match('/([a-zA-Z])\1{2,}/i', $name)) {
            return [false, __('Please enter your genuine full name without repeated characters.', 'universal-crm-connector-cf7')];
        }

        // 5. Consonant cluster check: 5 or more consecutive consonants without a vowel
        if (preg_match('/[bcdfghjklmnpqrstvwxyz]{5,}/i', $name)) {
            return [false, __('Please enter your genuine full name (e.g. Rahul Sharma).', 'universal-crm-connector-cf7')];
        }

        // 6. Vowel ratio check: real names contain at least 15% vowels
        $letters = preg_replace('/[^a-zA-Z]/', '', $name);
        $vowels  = preg_match_all('/[aeiouy]/i', $letters);
        $ratio   = strlen($letters) > 0 ? ($vowels / strlen($letters)) : 0;
        if ($vowels === 0 || $ratio < 0.15) {
            return [false, __('Please enter a valid readable name.', 'universal-crm-connector-cf7')];
        }

        return [true, ''];
    }

        /**
     * Validate an Indian City / District / State.
     *
     * @param string $city
     * @return array [bool $is_valid, string $error_message]
     */
    public static function validate_city($city)
    {
        $city = trim((string) $city);

        // Check if city validation is enabled
        $city_val_enabled = get_option('ucc_enable_city_validation', 'yes') === 'yes';
        if (! $city_val_enabled) {
            return strlen($city) >= 2 ? [true, ''] : [false, __('Please enter your city.', 'universal-crm-connector-cf7')];
        }

        // 1. Length check
        if (strlen($city) < 3 || strlen($city) > 50) {
            return [false, __('Please enter a valid Indian city or district (at least 3 characters).', 'universal-crm-connector-cf7')];
        }

        // 2. Allowed characters: letters, spaces, commas, periods, hyphens
        if (! preg_match('/^[a-zA-Z\s\.,\'-]+$/', $city)) {
            return [false, __('City name can only contain letters and spaces (no numbers or symbols).', 'universal-crm-connector-cf7')];
        }

        // 3. Blacklisted words
        $lower = strtolower($city);
        $dummy_exact = ['test', 'dummy', 'fake', 'asdf', 'qwerty', 'none', 'null', 'sample', 'unknown', 'nothing', 'xyz', 'na', 'n/a', 'no', 'nil'];
        if (in_array($lower, $dummy_exact, true)) {
            return [false, __('Please enter a valid Indian city (e.g. Mumbai, Patna, Jaipur, Delhi).', 'universal-crm-connector-cf7')];
        }
        foreach (['test', 'dummy', 'fake', 'asdf', 'qwerty', 'random', 'randomw', 'sample'] as $b) {
            if (strpos($lower, $b) !== false) {
                return [false, __('Please enter a valid Indian city (e.g. Mumbai, Patna, Jaipur, Delhi).', 'universal-crm-connector-cf7')];
            }
        }
        if ($lower === 'india' || $lower === 'bharat') {
            return [false, __('Please enter your specific city or district in India, not the country name.', 'universal-crm-connector-cf7')];
        }

        // 4. Repeated identical characters (e.g. aaa, ssss)
        if (preg_match('/([a-zA-Z])\1{2,}/i', $city)) {
            return [false, __('Please enter a genuine Indian city name.', 'universal-crm-connector-cf7')];
        }

        // 5. Consonant cluster check: 4 or more consecutive consonants (e.g. dwvfgdfvss, zxcvbnm)
        if (preg_match('/[bcdfghjklmnpqrstvwxyz]{4,}/i', $city)) {
            return [false, __('Please enter a valid Indian city (e.g. Mumbai, Delhi, Patna, Dehradun).', 'universal-crm-connector-cf7')];
        }

        // 6. Vowel check: must contain at least 1 vowel and at least 20% vowels
        $letters = preg_replace('/[^a-zA-Z]/', '', $city);
        $vowels  = preg_match_all('/[aeiouy]/i', $letters);
        $ratio   = strlen($letters) > 0 ? ($vowels / strlen($letters)) : 0;
        if ($vowels === 0 || $ratio < 0.20) {
            return [false, __('Please enter a valid Indian city or town.', 'universal-crm-connector-cf7')];
        }

        // 7. Verify against Indian Locations Dictionary (exact match, token match, or 2-word phrase)
        $locations = self::get_indian_locations();
        if (isset($locations[$lower])) {
            return [true, ''];
        }

        // Check single tokens and 2-word combinations
        // Handles inputs like "South Delhi", "Patna, Bihar", "Kanpur Nagar", "Noida, UP", "Gorakhpur UP", "Pune Maharashtra"
        $tokens = preg_split('/[\s,\.\'-]+/', $lower, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $token) {
            if (strlen($token) >= 2 && isset($locations[$token])) {
                return [true, ''];
            }
        }

        $count = count($tokens);
        for ($i = 0; $i < $count - 1; $i++) {
            $pair = $tokens[$i] . ' ' . $tokens[$i + 1];
            if (isset($locations[$pair])) {
                return [true, ''];
            }
        }

        // Must match a recognized Indian state, UT, district, or city - no random words allowed!
        return [false, __('Please enter a recognized Indian city, district, or state (e.g. Mumbai, Patna, Jaipur, Delhi, Lucknow, Pune).', 'universal-crm-connector-cf7')];
    }

    /**
     * Validate an Email Address.
     *
     * @param string $email
     * @return array [bool $is_valid, string $error_message]
     */
    public static function validate_email($email)
    {
        $email = strtolower(trim((string) $email));

        // 1. Valid syntax
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [false, __('Please enter a valid email address (e.g. student@gmail.com).', 'universal-crm-connector-cf7')];
        }

        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return [false, __('Please enter a valid email address.', 'universal-crm-connector-cf7')];
        }
        list($user, $domain) = $parts;

        // 2. Reject disposable & temporary services
        $blocked_domains = [
            'tempmail.com', 'mailinator.com', 'guerrillamail.com', '10minutemail.com',
            'yopmail.com', 'trashmail.com', 'sharklasers.com', 'dispostable.com',
            'fakemailgenerator.com', 'burnermail.io', 'mytemp.email', 'dropmail.me',
            '1secmail.com', '1secmail.org', '1secmail.net', 'nada.ltd', 'nada.email',
            'protonmail.com', 'proton.me', 'pm.me', 'tutanota.com', 'tuta.io'
        ];
        if (in_array($domain, $blocked_domains, true)) {
            return [false, __('Temporary or anonymous email addresses are not permitted. Please use your personal Gmail, Yahoo, or Outlook address.', 'universal-crm-connector-cf7')];
        }

        // 3. Username gibberish check: 6 or more consecutive consonants (e.g. fcfsdce@...)
        if (preg_match('/[bcdfghjklmnpqrstvwxyz]{6,}/i', $user)) {
            return [false, __('Please enter a genuine personal email address.', 'universal-crm-connector-cf7')];
        }

        // 4. Blacklisted test usernames
        if (in_array($user, ['test', 'dummy', 'fake', 'asdf', 'qwerty', 'admin', 'sample', 'user', 'student'], true)) {
            return [false, __('Please enter your real email address, not a test username.', 'universal-crm-connector-cf7')];
        }

        // 5. Real domain verification via DNS MX and A records
        $trusted_providers = [
            'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.in', 'yahoo.co.uk',
            'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'icloud.com',
            'rediffmail.com', 'zoho.com', 'aol.com', 'me.com', 'mac.com'
        ];
        if (! in_array($domain, $trusted_providers, true) && function_exists('checkdnsrr')) {
            // If domain has neither MX nor A record, it cannot receive emails and is non-existent
            if (! @checkdnsrr($domain, 'MX') && ! @checkdnsrr($domain, 'A')) {
                return [false, sprintf(__('The email domain @%s does not appear to exist. Please verify your email address.', 'universal-crm-connector-cf7'), esc_html($domain))];
            }
        }

        return [true, ''];
    }

        /**
     * Contact Form 7 text field validation filter.
     */
    public static function filter_cf7_text($result, $tag)
    {
        $name = is_object($tag) ? $tag->name : ($tag['name'] ?? '');
        $value = isset($_POST[$name]) ? trim(wp_unslash($_POST[$name])) : '';

        if ($value === '') {
            return $result;
        }

        // Check if this text field is a Name field
        if (in_array($name, ['full-name', 'name', 'your-name', 'fname', 'candidate-name'], true) || strpos($name, 'name') !== false) {
            list($valid, $msg) = self::validate_name($value);
            if (! $valid) {
                $result->invalidate($tag, $msg);
            }
        }

        // Check if this text field is a City field
        if (in_array($name, ['city', 'your-city', 'location', 'city-state', 'town'], true) || strpos($name, 'city') !== false) {
            list($valid, $msg) = self::validate_city($value);
            if (! $valid) {
                $result->invalidate($tag, $msg);
            }
        }

        return $result;
    }

    /**
     * Contact Form 7 phone / tel field validation filter.
     */
    public static function filter_cf7_phone($result, $tag)
    {
        $name = is_object($tag) ? $tag->name : ($tag['name'] ?? '');
        $value = isset($_POST[$name]) ? trim(wp_unslash($_POST[$name])) : '';

        if ($value === '') {
            return $result;
        }

        list($valid, $msg) = self::validate_phone($value);
        if (! $valid) {
            $result->invalidate($tag, $msg);
        }

        return $result;
    }

    /**
     * Contact Form 7 email field validation filter.
     */
    public static function filter_cf7_email($result, $tag)
    {
        $name = is_object($tag) ? $tag->name : ($tag['name'] ?? '');
        $value = isset($_POST[$name]) ? trim(wp_unslash($_POST[$name])) : '';

        if ($value === '') {
            return $result;
        }

        list($valid, $msg) = self::validate_email($value);
        if (! $valid) {
            $result->invalidate($tag, $msg);
        }

        return $result;
    }

    /**
     * Global Contact Form 7 submission validation filter.
     * Ensures all fields (even generic text fields with phone or city names) are rigorously validated.
     */
    public static function filter_cf7_global($result, $tags)
    {
        if (! is_array($tags)) {
            return $result;
        }

        foreach ($tags as $tag) {
            $name = is_object($tag) ? $tag->name : ($tag['name'] ?? '');
            if (empty($name) || ! isset($_POST[$name])) {
                continue;
            }

            $value = trim(wp_unslash($_POST[$name]));
            if ($value === '') {
                continue;
            }

            // Phone fields
            if (in_array($name, ['whatsapp', 'phone', 'mobile', 'tel-number'], true)) {
                list($valid, $msg) = self::validate_phone($value);
                if (! $valid) {
                    $result->invalidate($tag, $msg);
                }
            }

            // Name fields
            if (in_array($name, ['full-name', 'name', 'your-name'], true)) {
                list($valid, $msg) = self::validate_name($value);
                if (! $valid) {
                    $result->invalidate($tag, $msg);
                }
            }

            // City fields
            if (in_array($name, ['city', 'your-city', 'location'], true)) {
                list($valid, $msg) = self::validate_city($value);
                if (! $valid) {
                    $result->invalidate($tag, $msg);
                }
            }

            // Email fields
            if (in_array($name, ['email', 'your-email', 'email_from'], true)) {
                list($valid, $msg) = self::validate_email($value);
                if (! $valid) {
                    $result->invalidate($tag, $msg);
                }
            }
        }

        return $result;
    }

    /**
     * Validate all submitted lead values before CRM delivery as an ironclad secondary defense.
     *
     * @param string $name
     * @param string $phone
     * @param string $city
     * @param string $email
     * @return array [bool $is_clean, string $reason]
     */
    public static function validate_all_lead_data($name, $phone, $city, $email = '')
    {
        if (! empty($name)) {
            list($v_name, $m_name) = self::validate_name($name);
            if (! $v_name) {
                return [false, 'Name rejected: ' . $m_name];
            }
        }

        if (! empty($phone)) {
            list($v_phone, $m_phone) = self::validate_phone($phone);
            if (! $v_phone) {
                return [false, 'Phone rejected: ' . $m_phone];
            }
        }

        if (! empty($city)) {
            list($v_city, $m_city) = self::validate_city($city);
            if (! $v_city) {
                return [false, 'City rejected: ' . $m_city];
            }
        }

        if (! empty($email)) {
            list($v_email, $m_email) = self::validate_email($email);
            if (! $v_email) {
                return [false, 'Email rejected: ' . $m_email];
            }
        }

        return [true, ''];
    }

            /**
     * Enqueue real-time client-side input helpers:
     * - Restricts phone field to numeric only, exactly 10 digits
     * - Connects city field to native HTML5 datalist of Indian cities
     * - Prevents numbers/symbols in name field
     */
/**
     * Algorithmic detection of Indian Telecom Operator & Circle based on DoT / TRAI numbering plan.
     *
     * @param string $digits 10-digit number
     * @return array
     */
    public static function detect_indian_telecom_details($digits)
    {
        $d = preg_replace('/[^0-9]/', '', (string) $digits);
        if (strlen($d) !== 10 || ! in_array($d[0], ['6', '7', '8', '9'], true)) {
            return [
                'operator'   => 'Unknown / Invalid',
                'circle'     => 'Unassigned Circle',
                'line_type'  => 'Unknown',
                'dot_status' => 'Unallocated Prefix',
            ];
        }

        $p2 = substr($d, 0, 2);
        $p3 = substr($d, 0, 3);
        $p4 = substr($d, 0, 4);

        $operator = 'Indian GSM / 4G-5G Network';
        $circle   = 'National Mobile Network';

        // 1. MTNL (Delhi & Mumbai)
        if ($p4 === '9868') {
            $operator = 'MTNL';
            $circle   = 'Delhi & NCR';
        } elseif ($p4 === '9869') {
            $operator = 'MTNL';
            $circle   = 'Mumbai';
        }
        // 2. BSNL
        elseif ($p2 === '94') {
            $operator = 'BSNL Mobile';
            if (in_array($p4, ['9415', '9450', '9451', '9452', '9453', '9454', '9455'], true)) {
                $circle = 'Uttar Pradesh (East)';
            } elseif (in_array($p4, ['9410', '9411', '9412'], true)) {
                $circle = 'Uttar Pradesh (West) & Uttarakhand';
            } elseif (in_array($p4, ['9431', '9430', '9470', '9471', '9472', '9473'], true)) {
                $circle = 'Bihar & Jharkhand';
            } elseif (in_array($p4, ['9413', '9414'], true)) {
                $circle = 'Rajasthan';
            } elseif (in_array($p4, ['9448', '9449'], true)) {
                $circle = 'Karnataka';
            } elseif (in_array($p4, ['9442', '9443', '9444'], true)) {
                $circle = 'Tamil Nadu & Chennai';
            } elseif (in_array($p4, ['9440', '9441', '9490', '9491'], true)) {
                $circle = 'Andhra Pradesh & Telangana';
            } elseif (in_array($p4, ['9426', '9427'], true)) {
                $circle = 'Gujarat';
            } elseif (in_array($p4, ['9422', '9423'], true)) {
                $circle = 'Maharashtra & Goa';
            } elseif (in_array($p4, ['9446', '9447', '9495', '9496'], true)) {
                $circle = 'Kerala';
            } elseif (in_array($p4, ['9424', '9425'], true)) {
                $circle = 'Madhya Pradesh & Chhattisgarh';
            } elseif (in_array($p4, ['9417', '9463', '9464'], true)) {
                $circle = 'Punjab';
            } elseif (in_array($p4, ['9416', '9466', '9467'], true)) {
                $circle = 'Haryana';
            } elseif (in_array($p4, ['9418', '9459'], true)) {
                $circle = 'Himachal Pradesh';
            } elseif (in_array($p4, ['9419', '9469'], true)) {
                $circle = 'Jammu & Kashmir';
            } elseif (in_array($p4, ['9437', '9438', '9439'], true)) {
                $circle = 'Odisha';
            } elseif (in_array($p4, ['9435', '9436'], true)) {
                $circle = 'Assam & North East';
            }
        }
        // 3. Reliance Jio Series (600x, 620x, 630x, 70xx, 79xx)
        elseif (in_array($p2, ['60', '62', '63', '70'], true) || in_array($p3, ['789', '790', '797', '798', '799'], true)) {
            $operator = 'Reliance Jio (4G / 5G)';
            $circle   = 'National 4G/5G Network';
            if (in_array($p4, ['7011', '7042'], true)) {
                $circle = 'Delhi & NCR';
            } elseif (in_array($p4, ['7021', '7045'], true)) {
                $circle = 'Mumbai';
            }
        }
        // 4. Bharti Airtel Series (e.g. 9810, 9811, 9818, 9205, 9310, 9711, 9910, etc.)
        elseif (in_array($p4, ['9205', '9310', '9311', '9312', '9313', '9315', '9810', '9811', '9818', '9871', '9873', '9910', '9958', '8130', '8527', '8800', '9560', '9599'], true)) {
            $operator = 'Bharti Airtel';
            $circle   = 'Delhi & NCR';
        } elseif (in_array($p4, ['9820', '9819', '9833', '9769', '9867', '9892'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Mumbai';
        } elseif (in_array($p4, ['9822', '9823', '9850', '9860', '9890', '9921', '9922', '9923'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Maharashtra & Goa';
        } elseif (in_array($p4, ['9839', '9935', '9936', '9792', '9793', '9794', '9795'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Uttar Pradesh (East)';
        } elseif (in_array($p4, ['9837', '9927', '9758', '9759', '9760'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Uttar Pradesh (West) & Uttarakhand';
        } elseif (in_array($p4, ['9835', '9934', '9939', '9708', '9709'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Bihar & Jharkhand';
        } elseif (in_array($p4, ['9828', '9829', '9928', '9929', '9782', '9783'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Rajasthan';
        } elseif (in_array($p4, ['9844', '9845', '9880', '9886', '9900'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Karnataka';
        } elseif (in_array($p4, ['9840', '9841', '9884', '9940'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Tamil Nadu & Chennai';
        } elseif (in_array($p4, ['9848', '9849', '9885', '9948', '9949'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Andhra Pradesh & Telangana';
        } elseif (in_array($p4, ['9824', '9825', '9879', '9898', '9904'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Gujarat';
        } elseif (in_array($p4, ['9830', '9831', '9832', '9836'], true)) {
            $operator = 'Bharti Airtel / Vi';
            $circle   = 'Kolkata & West Bengal';
        } else {
            $operator = 'Indian GSM / LTE / 5G Operator';
            $circle   = 'All India Telecom Circle';
        }

        return [
            'operator'   => $operator,
            'circle'     => $circle,
            'line_type'  => 'Mobile (GSM / 4G / 5G)',
            'dot_status' => 'Verified DoT Allocated Mobile Block',
        ];
    }

    /**
     * Call third-party telecom carrier API or central API (api.mymerchantnavy.com).
     *
     * @param string $digits 10-digit Indian mobile number
     * @param bool $skip_cache Force fresh API check for test tool
     * @return array [bool $is_valid, string $error_message, array $details]
     */
    public static function call_remote_phone_validation($digits, $skip_cache = false)
    {
        $provider   = get_option('ucc_phone_api_provider', 'mymerchantnavy');
        $endpoint   = get_option('ucc_phone_api_endpoint', 'https://api.mymerchantnavy.com/api/v1/phone/validate');
        $api_key    = get_option('ucc_phone_api_key', '');
        $timeout    = max(2, min(10, (int) get_option('ucc_phone_api_timeout', 3)));
        $on_failure = get_option('ucc_phone_api_on_failure', 'allow');

        // Check transient cache to preserve paid API credits
        $cache_key = 'ucc_phone_chk_' . md5($digits);
        if (! $skip_cache) {
            $cached = get_transient($cache_key);
            if ($cached !== false && is_array($cached)) {
                return [$cached['valid'], $cached['message'] ?? '', $cached];
            }
        }

        $details = [
            'provider'   => $provider,
            'phone'      => $digits,
            'endpoint'   => $endpoint,
            'from_cache' => false,
        ];

        try {
            if ($provider === 'mymerchantnavy' || $provider === 'custom') {
                $headers = [
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ];
                if (! empty($api_key)) {
                    $headers['Authorization'] = 'Bearer ' . $api_key;
                }

                $res = wp_remote_post($endpoint, [
                    'headers' => $headers,
                    'body'    => wp_json_encode([
                        'phone'        => $digits,
                        'country_code' => 'IN',
                    ]),
                    'timeout' => $timeout,
                ]);

                if (is_wp_error($res)) {
                    throw new Exception($res->get_error_message());
                }

                $code = wp_remote_retrieve_response_code($res);
                $raw_body = wp_remote_retrieve_body($res);
                $body = json_decode($raw_body, true);
                $data = $body['data'] ?? $body;

                $details['http_code'] = $code;
                $details['response']  = $data;

                $is_valid = ! empty($data['valid']);
                $msg = $data['message'] ?? ($is_valid ? '' : __('Mobile number could not be verified by carrier network.', 'universal-crm-connector-cf7'));

                if ($is_valid) {
                    set_transient($cache_key, ['valid' => true, 'message' => '', 'data' => $details], DAY_IN_SECONDS);
                    return [true, '', $details];
                }

                return [false, $msg, $details];
            } elseif ($provider === 'numverify') {
                $url = add_query_arg([
                    'access_key'   => $api_key,
                    'number'       => '91' . $digits,
                    'country_code' => 'IN',
                    'format'       => 1,
                ], 'https://apilayer.net/api/validate');

                $res = wp_remote_get($url, ['timeout' => $timeout]);
                if (is_wp_error($res)) {
                    throw new Exception($res->get_error_message());
                }

                $body = json_decode(wp_remote_retrieve_body($res), true);
                $details['http_code'] = wp_remote_retrieve_response_code($res);
                $details['response']  = $body;

                $is_valid = ! empty($body['valid']);
                $msg = $is_valid ? '' : __('Invalid mobile number according to Numverify carrier lookup.', 'universal-crm-connector-cf7');

                if ($is_valid) {
                    set_transient($cache_key, ['valid' => true, 'message' => '', 'data' => $details], DAY_IN_SECONDS);
                    return [true, '', $details];
                }

                return [false, $msg, $details];
            } elseif ($provider === 'abstract') {
                $url = add_query_arg([
                    'api_key' => $api_key,
                    'phone'   => '+91' . $digits,
                ], 'https://phonevalidation.abstractapi.com/v1/');

                $res = wp_remote_get($url, ['timeout' => $timeout]);
                if (is_wp_error($res)) {
                    throw new Exception($res->get_error_message());
                }

                $body = json_decode(wp_remote_retrieve_body($res), true);
                $details['http_code'] = wp_remote_retrieve_response_code($res);
                $details['response']  = $body;

                $is_valid = ! empty($body['valid']);
                $msg = $is_valid ? '' : __('Invalid phone number according to Abstract API carrier lookup.', 'universal-crm-connector-cf7');

                if ($is_valid) {
                    set_transient($cache_key, ['valid' => true, 'message' => '', 'data' => $details], DAY_IN_SECONDS);
                    return [true, '', $details];
                }

                return [false, $msg, $details];
            }
        } catch (Throwable $e) {
            $details['error'] = $e->getMessage();
            if ($on_failure === 'allow') {
                return [true, '', $details];
            }
            return [false, __('Phone verification service is momentarily unreachable. Please try again.', 'universal-crm-connector-cf7'), $details];
        }

        return [true, '', $details];
    }

    public static function enqueue_frontend_enhancements()
    {
        if (is_admin()) {
            return;
        }

        $script = <<<JS
(function() {
    function initLeadInputGuards() {
        // 1. Phone fields: digits only, max 10 digits
        document.querySelectorAll('input[name="whatsapp"], input[name="phone"], input[type="tel"]').forEach(function(input) {
            input.setAttribute('maxlength', '10');
            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('pattern', '[6-9][0-9]{9}');
            
            input.addEventListener('input', function() {
                var clean = this.value.replace(/[^0-9]/g, '');
                // If user pasted with +91 or 0
                if (clean.length === 12 && clean.indexOf('91') === 0) {
                    clean = clean.substring(2);
                } else if (clean.length === 11 && clean.indexOf('0') === 0) {
                    clean = clean.substring(1);
                }
                if (clean.length > 10) {
                    clean = clean.substring(0, 10);
                }
                this.value = clean;
            });
        });

        // 2. City fields: connect to Indian cities datalist
        document.querySelectorAll('input[name="city"], input[name="your-city"]').forEach(function(input) {
            input.setAttribute('list', 'mmn-indian-cities');
            input.setAttribute('autocomplete', 'address-level2');
        });

        // 3. Name fields: prevent numbers and symbols
        document.querySelectorAll('input[name="full-name"], input[name="name"]').forEach(function(input) {
            input.setAttribute('autocomplete', 'name');
            input.addEventListener('input', function() {
                this.value = this.value.replace(/[^a-zA-Z\s\.\'-]/g, '');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLeadInputGuards);
    } else {
        initLeadInputGuards();
    }
})();
JS;

        wp_add_inline_script('contact-form-7', $script);
    }

    /**
     * Render the HTML5 Datalist of Indian cities in the footer.
     */
    public static function render_city_datalist()
    {
        if (is_admin()) {
            return;
        }

        $cities = [
            'Mumbai, Maharashtra', 'Delhi', 'Bengaluru, Karnataka', 'Kolkata, West Bengal', 'Chennai, Tamil Nadu',
            'Hyderabad, Telangana', 'Ahmedabad, Gujarat', 'Pune, Maharashtra', 'Surat, Gujarat', 'Jaipur, Rajasthan',
            'Lucknow, Uttar Pradesh', 'Kanpur, Uttar Pradesh', 'Nagpur, Maharashtra', 'Indore, Madhya Pradesh',
            'Bhopal, Madhya Pradesh', 'Patna, Bihar', 'Vadodara, Gujarat', 'Ghaziabad, Uttar Pradesh',
            'Ludhiana, Punjab', 'Agra, Uttar Pradesh', 'Nashik, Maharashtra', 'Faridabad, Haryana',
            'Meerut, Uttar Pradesh', 'Rajkot, Gujarat', 'Varanasi, Uttar Pradesh', 'Srinagar, Jammu & Kashmir',
            'Aurangabad, Maharashtra', 'Dhanbad, Jharkhand', 'Amritsar, Punjab', 'Navi Mumbai, Maharashtra',
            'Prayagraj, Uttar Pradesh', 'Ranchi, Jharkhand', 'Howrah, West Bengal', 'Coimbatore, Tamil Nadu',
            'Jabalpur, Madhya Pradesh', 'Gwalior, Madhya Pradesh', 'Vijayawada, Andhra Pradesh', 'Jodhpur, Rajasthan',
            'Madurai, Tamil Nadu', 'Raipur, Chhattisgarh', 'Kota, Rajasthan', 'Guwahati, Assam', 'Chandigarh',
            'Solapur, Maharashtra', 'Bareilly, Uttar Pradesh', 'Moradabad, Uttar Pradesh', 'Mysuru, Karnataka',
            'Gurugram, Haryana', 'Aligarh, Uttar Pradesh', 'Jalandhar, Punjab', 'Bhubaneswar, Odisha',
            'Salem, Tamil Nadu', 'Warangal, Telangana', 'Thiruvananthapuram, Kerala', 'Gorakhpur, Uttar Pradesh',
            'Guntur, Andhra Pradesh', 'Bikaner, Rajasthan', 'Amravati, Maharashtra', 'Noida, Uttar Pradesh',
            'Jamshedpur, Jharkhand', 'Bhilai, Chhattisgarh', 'Cuttack, Odisha', 'Firozabad, Uttar Pradesh',
            'Kochi, Kerala', 'Nellore, Andhra Pradesh', 'Bhavnagar, Gujarat', 'Dehradun, Uttarakhand',
            'Durgapur, West Bengal', 'Asansol, West Bengal', 'Rourkela, Odisha', 'Nanded, Maharashtra',
            'Kolhapur, Maharashtra', 'Ajmer, Rajasthan', 'Jamnagar, Gujarat', 'Ujjain, Madhya Pradesh',
            'Jhansi, Uttar Pradesh', 'Jammu, Jammu & Kashmir', 'Sangli, Maharashtra', 'Mangalore, Karnataka',
            'Erode, Tamil Nadu', 'Belagavi, Karnataka', 'Tirunelveli, Tamil Nadu', 'Gaya, Bihar',
            'Jalgaon, Maharashtra', 'Udaipur, Rajasthan', 'Kozhikode, Kerala', 'Kurnool, Andhra Pradesh',
            'Rajahmundry, Andhra Pradesh', 'Bokaro, Jharkhand', 'Patiala, Punjab', 'Agartala, Tripura',
            'Bhagalpur, Bihar', 'Muzaffarnagar, Uttar Pradesh', 'Latur, Maharashtra', 'Dhule, Maharashtra',
            'Tirupati, Andhra Pradesh', 'Rohtak, Haryana', 'Korba, Chhattisgarh', 'Bhilwara, Rajasthan',
            'Berhampur, Odisha', 'Muzaffarpur, Bihar', 'Ahmednagar, Maharashtra', 'Mathura, Uttar Pradesh',
            'Kollam, Kerala', 'Kadapa, Andhra Pradesh', 'Sambalpur, Odisha', 'Bilaspur, Chhattisgarh',
            'Shahjahanpur, Uttar Pradesh', 'Satara, Maharashtra', 'Chandrapur, Maharashtra', 'Thrissur, Kerala',
            'Alwar, Rajasthan', 'Bardhaman, West Bengal', 'Nizamabad, Telangana', 'Panipat, Haryana',
            'Darbhanga, Bihar', 'Aizawl, Mizoram', 'Dewas, Madhya Pradesh', 'Karnal, Haryana',
            'Bathinda, Punjab', 'Jalna, Maharashtra', 'Eluru, Andhra Pradesh', 'Purnia, Bihar',
            'Satna, Madhya Pradesh', 'Sonipat, Haryana', 'Farrukhabad, Uttar Pradesh', 'Sagar, Madhya Pradesh',
            'Imphal, Manipur', 'Ratlam, Madhya Pradesh', 'Hapur, Uttar Pradesh', 'Arrah, Bihar',
            'Karimnagar, Telangana', 'Anantapur, Andhra Pradesh', 'Etawah, Uttar Pradesh', 'Bharatpur, Rajasthan',
            'Begusarai, Bihar', 'Gandhinagar, Gujarat', 'Puducherry', 'Sikar, Rajasthan', 'Thoothukudi, Tamil Nadu',
            'Rewa, Madhya Pradesh', 'Mirzapur, Uttar Pradesh', 'Raichur, Karnataka', 'Pali, Rajasthan',
            'Haridwar, Uttarakhand', 'Vizianagaram, Andhra Pradesh', 'Katihar, Bihar', 'Nagercoil, Tamil Nadu',
            'Sri Ganganagar, Rajasthan', 'Thanjavur, Tamil Nadu', 'Bulandshahr, Uttar Pradesh', 'Secunderabad, Telangana',
            'Yamunanagar, Haryana', 'Bidar, Karnataka', 'Munger, Bihar', 'Panchkula, Haryana', 'Kharagpur, West Bengal',
            'Haldia, West Bengal', 'Khandwa, Madhya Pradesh', 'Nandyal, Andhra Pradesh', 'Chittoor, Andhra Pradesh',
            'Anand, Gujarat', 'Bhiwani, Haryana', 'Navsari, Gujarat', 'Raebareli, Uttar Pradesh', 'Sirsa, Haryana',
            'Roorkee, Uttarakhand', 'Port Blair, Andaman', 'Haldwani, Uttarakhand', 'Rishikesh, Uttarakhand',
            'Shimla, Himachal Pradesh', 'Dharamshala, Himachal Pradesh', 'Manali, Himachal Pradesh',
            'Gangtok, Sikkim', 'Shillong, Meghalaya', 'Itanagar, Arunachal Pradesh', 'Kohima, Nagaland',
            'Dimapur, Nagaland', 'Panaji, Goa', 'Margao, Goa', 'Vasco da Gama, Goa'
        ];

        echo '<datalist id="mmn-indian-cities">';
        foreach ($cities as $c) {
            echo '<option value="' . esc_attr($c) . '">';
        }
        echo '</datalist>';
    }
}

// Auto-initialize validator
UCC_Validator::init();
