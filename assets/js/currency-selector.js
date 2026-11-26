/**
 * PRAC Searchable Currency Selector - HARDENED VERSION
 * Provides a searchable dropdown for selecting any currency.
 * Optimized for maximum visibility and crash resistance.
 */

const ALL_CURRENCIES = [
    { code: 'USD', name: 'US Dollar', symbol: '$' },
    { code: 'EUR', name: 'Euro', symbol: '€' },
    { code: 'GBP', name: 'British Pound', symbol: '£' },
    { code: 'MAD', name: 'Moroccan Dirham', symbol: 'DH' },
    { code: 'JPY', name: 'Japanese Yen', symbol: '¥' },
    { code: 'CAD', name: 'Canadian Dollar', symbol: 'C$' },
    { code: 'AUD', name: 'Australian Dollar', symbol: 'A$' },
    { code: 'CHF', name: 'Swiss Franc', symbol: 'Fr' },
    { code: 'CNY', name: 'Chinese Yuan', symbol: '¥' },
    { code: 'INR', name: 'Indian Rupee', symbol: '₹' },
    { code: 'NZD', name: 'New Zealand Dollar', symbol: 'NZ$' },
    { code: 'SGD', name: 'Singapore Dollar', symbol: 'S$' },
    { code: 'HKD', name: 'Hong Kong Dollar', symbol: 'HK$' },
    { code: 'SEK', name: 'Swedish Krona', symbol: 'kr' },
    { code: 'NOK', name: 'Norwegian Krone', symbol: 'kr' },
    { code: 'DKK', name: 'Danish Krone', symbol: 'kr' },
    { code: 'TRY', name: 'Turkish Lira', symbol: '₺' },
    { code: 'RUB', name: 'Russian Ruble', symbol: '₽' },
    { code: 'BRL', name: 'Brazilian Real', symbol: 'R$' },
    { code: 'ZAR', name: 'South African Rand', symbol: 'R' },
    { code: 'MXN', name: 'Mexican Peso', symbol: '$' },
    { code: 'AED', name: 'UAE Dirham', symbol: 'د.إ' },
    { code: 'SAR', name: 'Saudi Riyal', symbol: '﷼' },
    { code: 'PLN', name: 'Polish Zloty', symbol: 'zł' },
    { code: 'THB', name: 'Thai Baht', symbol: '฿' },
    { code: 'IDR', name: 'Indonesian Rupiah', symbol: 'Rp' },
    { code: 'TWD', name: 'Taiwan Dollar', symbol: 'NT$' },
    { code: 'MYR', name: 'Malaysian Ringgit', symbol: 'RM' },
    { code: 'PHP', name: 'Philippine Peso', symbol: '₱' },
    { code: 'KRW', name: 'South Korean Won', symbol: '₩' },
    { code: 'ILS', name: 'Israeli New Shekel', symbol: '₪' },
    { code: 'CZK', name: 'Czech Koruna', symbol: 'Kč' },
    { code: 'CLP', name: 'Chilean Peso', symbol: '$' },
    { code: 'COP', name: 'Colombian Peso', symbol: '$' },
    { code: 'PEN', name: 'Peruvian Sol', symbol: 'S/.' },
    { code: 'ARS', name: 'Argentine Peso', symbol: '$' },
    { code: 'HUF', name: 'Hungarian Forint', symbol: 'Ft' },
    { code: 'RON', name: 'Romanian Leu', symbol: 'lei' },
    { code: 'VND', name: 'Vietnamese Dong', symbol: '₫' },
    { code: 'EGP', name: 'Egyptian Pound', symbol: 'E£' },
    { code: 'NGN', name: 'Nigerian Naira', symbol: '₦' },
    { code: 'PKR', name: 'Pakistani Rupee', symbol: '₨' },
    { code: 'KES', name: 'Kenyan Shilling', symbol: 'KSh' },
    { code: 'GHS', name: 'Ghanaian Cedi', symbol: 'GH₵' },
    { code: 'DZD', name: 'Algerian Dinar', symbol: 'د.ج' },
    { code: 'TND', name: 'Tunisian Dinar', symbol: 'د.ت' },
    { code: 'QAR', name: 'Qatari Riyal', symbol: 'ر.ق' },
    { code: 'KWD', name: 'Kuwaiti Dinar', symbol: 'د.ك' },
    { code: 'BHD', name: 'Bahraini Dinar', symbol: '.د.ب' },
    { code: 'OMR', name: 'Omani Rial', symbol: 'ر.ع.' },
    { code: 'JOD', name: 'Jordanian Dinar', symbol: 'د.ا' },
    { code: 'LBP', name: 'Lebanese Pound', symbol: 'ل.ل' },
    { code: 'IQD', name: 'Iraqi Dinar', symbol: 'د.ع' },
    { code: 'AFN', name: 'Afghan Afghani', symbol: '؋' },
    { code: 'ALL', name: 'Albanian Lek', symbol: 'L' },
    { code: 'AMD', name: 'Armenian Dram', symbol: '֏' },
    { code: 'AOA', name: 'Angolan Kwanza', symbol: 'Kz' },
    { code: 'AWG', name: 'Aruban Florin', symbol: 'ƒ' },
    { code: 'AZN', name: 'Azerbaijani Manat', symbol: '₼' },
    { code: 'BAM', name: 'Bosnia-Herzegovina Convertible Mark', symbol: 'KM' },
    { code: 'BBD', name: 'Barbadian Dollar', symbol: '$' },
    { code: 'BDT', name: 'Bangladeshi Taka', symbol: '৳' },
    { code: 'BGN', name: 'Bulgarian Lev', symbol: 'лв' },
    { code: 'BIF', name: 'Burundian Franc', symbol: 'FBu' },
    { code: 'BMD', name: 'Bermudan Dollar', symbol: '$' },
    { code: 'BND', name: 'Brunei Dollar', symbol: '$' },
    { code: 'BOB', name: 'Bolivian Boliviano', symbol: 'Bs.' },
    { code: 'BSD', name: 'Bahamian Dollar', symbol: '$' },
    { code: 'BTN', name: 'Bhutanese Ngultrum', symbol: 'Nu.' },
    { code: 'BWP', name: 'Botswanan Pula', symbol: 'P' },
    { code: 'BYN', name: 'Belarusian Ruble', symbol: 'Br' },
    { code: 'BZE', name: 'Belize Dollar', symbol: 'BZ$' },
    { code: 'CDF', name: 'Congolese Franc', symbol: 'FC' },
    { code: 'CRC', name: 'Costa Rican Colón', symbol: '₡' },
    { code: 'CUP', name: 'Cuban Peso', symbol: '$' },
    { code: 'CVE', name: 'Cape Verdean Escudo', symbol: '$' },
    { code: 'DJF', name: 'Djiboutian Franc', symbol: 'Fdj' },
    { code: 'DOP', name: 'Dominican Peso', symbol: 'RD$' },
    { code: 'ERN', name: 'Eritrean Nakfa', symbol: 'Nfk' },
    { code: 'ETB', name: 'Ethiopian Birr', symbol: 'Br' },
    { code: 'FJD', name: 'Fijian Dollar', symbol: '$' },
    { code: 'FKP', name: 'Falkland Islands Pound', symbol: '£' },
    { code: 'GEL', name: 'Georgian Lari', symbol: '₾' },
    { code: 'GIP', name: 'Gibraltar Pound', symbol: '£' },
    { code: 'GMD', name: 'Gambian Dalasi', symbol: 'D' },
    { code: 'GNF', name: 'Guinean Franc', symbol: 'FG' },
    { code: 'GTQ', name: 'Guatemalan Quetzal', symbol: 'Q' },
    { code: 'GYD', name: 'Guyanaese Dollar', symbol: '$' },
    { code: 'HNL', name: 'Honduran Lempira', symbol: 'L' },
    { code: 'HRK', name: 'Croatian Kuna', symbol: 'kn' },
    { code: 'HTG', name: 'Haitian Gourde', symbol: 'G' },
    { code: 'ISK', name: 'Icelandic Króna', symbol: 'kr' },
    { code: 'JMD', name: 'Jamaican Dollar', symbol: 'J$' },
    { code: 'KGS', name: 'Kyrgystani Som', symbol: 'лв' },
    { code: 'KHR', name: 'Cambodian Riel', symbol: '៛' },
    { code: 'KMF', name: 'Comorian Franc', symbol: 'CF' },
    { code: 'KPW', name: 'North Korean Won', symbol: '₩' },
    { code: 'KYD', name: 'Cayman Islands Dollar', symbol: '$' },
    { code: 'KZT', name: 'Kazakhstani Tenge', symbol: '₸' },
    { code: 'LAK', name: 'Laotian Kip', symbol: '₭' },
    { code: 'LKR', name: 'Sri Lankan Rupee', symbol: 'Rs' },
    { code: 'LRD', name: 'Liberian Dollar', symbol: '$' },
    { code: 'LSL', name: 'Lesotho Loti', symbol: 'L' },
    { code: 'LYD', name: 'Libyan Dinar', symbol: 'ل.د' },
    { code: 'MDL', name: 'Moldovan Leu', symbol: 'L' },
    { code: 'MGA', name: 'Malagasy Ariary', symbol: 'Ar' },
    { code: 'MKD', name: 'Macedonian Denar', symbol: 'ден' },
    { code: 'MMK', name: 'Myanmar Kyat', symbol: 'K' },
    { code: 'MNT', name: 'Mongolian Tugrik', symbol: '₮' },
    { code: 'MOP', name: 'Macanese Pataca', symbol: 'MOP$' },
    { code: 'MRU', name: 'Mauritanian Ouguiya', symbol: 'UM' },
    { code: 'MUR', name: 'Mauritian Rupee', symbol: '₨' },
    { code: 'MVR', name: 'Maldivian Rufiyaa', symbol: 'Rf' },
    { code: 'MWK', name: 'Malawian Kwacha', symbol: 'MK' },
    { code: 'MZN', name: 'Mozambican Metical', symbol: 'MT' },
    { code: 'NAD', name: 'Namibian Dollar', symbol: '$' },
    { code: 'NIO', name: 'Nicaraguan Córdoba', symbol: 'C$' },
    { code: 'NPR', name: 'Nepalese Rupee', symbol: 'Rs' },
    { code: 'PAB', name: 'Panamanian Balboa', symbol: 'B/.' },
    { code: 'PGK', name: 'Papua New Guinean Kina', symbol: 'K' },
    { code: 'PYG', name: 'Paraguayan Guarani', symbol: '₲' },
    { code: 'RSD', name: 'Serbian Dinar', symbol: 'дин.' },
    { code: 'RWF', name: 'Rwandan Franc', symbol: 'FRw' },
    { code: 'SBD', name: 'Solomon Islands Dollar', symbol: '$' },
    { code: 'SCR', name: 'Seychellois Rupee', symbol: '₨' },
    { code: 'SDG', name: 'Sudanese Pound', symbol: 'ج.س.' },
    { code: 'SHP', name: 'Saint Helena Pound', symbol: '£' },
    { code: 'SLL', name: 'Sierra Leonean Leone', symbol: 'Le' },
    { code: 'SOS', name: 'Somali Shilling', symbol: 'S' },
    { code: 'SRD', name: 'Surinamese Dollar', symbol: '$' },
    { code: 'SSP', name: 'South Sudanese Pound', symbol: '£' },
    { code: 'STN', name: 'São Tomé & Príncipe Dobra', symbol: 'Db' },
    { code: 'SYP', name: 'Syrian Pound', symbol: '£' },
    { code: 'SZL', name: 'Swazi Lilangeni', symbol: 'L' },
    { code: 'TJS', name: 'Tajikistani Somoni', symbol: 'SM' },
    { code: 'TMT', name: 'Turkmenistani Manat', symbol: 'T' },
    { code: 'TOP', name: 'Tongan Paʻanga', symbol: 'T$' },
    { code: 'TTD', name: 'Trinidad & Tobago Dollar', symbol: 'TT$' },
    { code: 'TZS', name: 'Tanzanian Shilling', symbol: 'TSh' },
    { code: 'UAH', name: 'Ukrainian Hryvnia', symbol: '₴' },
    { code: 'UGX', name: 'Ugandan Shilling', symbol: 'USh' },
    { code: 'UYU', name: 'Uruguayan Peso', symbol: '$U' },
    { code: 'UZS', name: 'Uzbekistani Som', symbol: 'лв' },
    { code: 'VES', name: 'Venezuelan Bolívar', symbol: 'Bs.S' },
    { code: 'VUV', name: 'Vanuatu Vatu', symbol: 'VT' },
    { code: 'WST', name: 'Samoan Tala', symbol: 'WS$' },
    { code: 'XAF', name: 'Central African CFA Franc', symbol: 'FCFA' },
    { code: 'XCD', name: 'East Caribbean Dollar', symbol: '$' },
    { code: 'XOF', name: 'West African CFA Franc', symbol: 'CFA' },
    { code: 'XPF', name: 'CFP Franc', symbol: '₣' },
    { code: 'YER', name: 'Yemeni Rial', symbol: '﷼' },
    { code: 'ZMW', name: 'Zambian Kwacha', symbol: 'ZK' }
];

class CurrencySelector {
    constructor(inputElement, options = {}) {
        try {
            this.input = typeof inputElement === 'string' ? document.getElementById(inputElement) : inputElement;
            if (!this.input) return;
            
            this.options = options;
            this.dataSource = options.dataSource || ALL_CURRENCIES;
            this.value = (this.input.value || options.defaultValue || (this.dataSource[0] ? this.dataSource[0].code : '')).toUpperCase();
            this.isOpen = false;
            
            this.init();
            console.log('✅ CurrencySelector initialized for:', this.input.id, 'with', this.dataSource.length, 'items');
        } catch (e) {
            console.error('❌ FATAL CurrencySelector error:', e);
            if (typeof showSelectorError === 'function') showSelectorError('Component Crash: ' + e.message);
        }
    }

    init() {
        // Create wrapper
        const wrapper = document.createElement('div');
        wrapper.className = 'currency-selector-wrapper';
        wrapper.style.cssText = 'position: relative; width: 100%; margin-bottom: 20px; display: block !important; visibility: visible !important; min-height: 52px;';
        
        this.input.parentNode.replaceChild(wrapper, this.input);
        this.input.style.display = 'none'; 
        wrapper.appendChild(this.input);

        // Selected display
        this.display = document.createElement('div');
        this.display.className = 'currency-selector-display';
        // FORCED INLINE STYLES FOR VISIBILITY
        this.display.style.cssText = `
            display: flex !important;
            align-items: center;
            gap: 12px;
            padding: 14px 18px;
            background: rgba(255, 255, 255, 0.12) !important;
            border: 2px solid #8b5cf6 !important;
            border-radius: 14px;
            cursor: pointer;
            color: white !important;
            font-size: 15px;
            min-height: 52px !important;
            visibility: visible !important;
            z-index: 10;
        `;
        
        this.updateDisplay();
        wrapper.appendChild(this.display);

        // Dropdown
        this.dropdown = document.createElement('div');
        this.dropdown.className = 'currency-selector-dropdown';
        
        // Search bar (RESTORED)
        const searchBox = document.createElement('div');
        searchBox.className = 'currency-selector-search';
        searchBox.style.cssText = 'position: relative; padding: 12px; border-bottom: 1px solid rgba(255,255,255,0.1); background: #1a1a1c;';
        
        const searchIcon = document.createElement('span');
        searchIcon.innerHTML = '🔍';
        searchIcon.style.cssText = 'position: absolute; left: 24px; top: 50%; transform: translateY(-50%); pointer-events: none; opacity: 0.6;';
        
        this.searchInput = document.createElement('input');
        this.searchInput.type = 'text';
        this.searchInput.placeholder = 'Type to search...';
        this.searchInput.style.cssText = 'width: 100%; padding: 10px 10px 10px 40px; background: #000; border: 1px solid #333; border-radius: 10px; color: white; outline: none;';
        
        searchBox.appendChild(searchIcon);
        searchBox.appendChild(this.searchInput);
        this.dropdown.appendChild(searchBox);

        // List container
        this.list = document.createElement('div');
        this.list.className = 'currency-selector-list';
        this.list.style.cssText = 'max-height: 250px; overflow-y: auto; background: #121214;';
        this.dropdown.appendChild(this.list);

        wrapper.appendChild(this.dropdown);

        // Events
        this.display.onclick = (e) => {
            e.stopPropagation();
            this.toggle();
        };

        this.searchInput.oninput = () => this.renderList(); // RESTORED
        this.searchInput.onclick = (e) => e.stopPropagation();

        document.addEventListener('click', () => this.close());

        this.renderList();
    }

    updateDisplay() {
        const curr = this.dataSource.find(c => c.code === this.value) || { code: this.value, name: this.value };
        this.display.innerHTML = `
            <span class="currency-flag" style="font-size: 22px;">${this.getIcon(curr.code)}</span>
            <span class="currency-code" style="font-weight: 800; color: #fff;">${curr.code}</span>
            <span class="currency-name-small" style="color: #9aa0a6; flex-grow: 1; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">${curr.name}</span>
            <span class="currency-chevron" style="opacity: 0.6;">⌄</span>
        `;
    }

    getIcon(code) {
        if (this.dataSource === ALL_CURRENCIES) {
            return CurrencySelector.getFlag(code);
        }
        const item = this.dataSource.find(c => c.code === code);
        return item ? (item.flag || '🏳️') : '🏳️';
    }

    static getFlag(code) {
        const emojiFlags = {
            'USD': '🇺🇸', 'EUR': '🇪🇺', 'GBP': '🇬🇧', 'MAD': '🇲🇦', 'JPY': '🇯🇵',
            'CAD': '🇨🇦', 'AUD': '🇦🇺', 'CHF': '🇨🇭', 'CNY': '🇨🇳', 'INR': '🇮🇳',
            'MXN': '🇲🇽', 'BRL': '🇧🇷', 'AED': '🇦🇪', 'SAR': '🇸🇦', 'ZAR': '🇿🇦',
            'TRY': '🇹🇷', 'SGD': '🇸🇬', 'NZD': '🇳🇿', 'HKD': '🇭🇰', 'SEK': '🇸🇪',
            'NOK': '🇳🇴', 'DKK': '🇩🇰', 'RUB': '🇷🇺', 'PLN': '🇵🇱', 'THB': '🇹🇭',
            'IDR': '🇮🇩', 'KRW': '🇰🇷', 'VND': '🇻🇳', 'EGP': '🇪🇬', 'NGN': '🇳🇬',
            'PKR': '🇵🇰', 'ILS': '🇮🇱', 'ARS': '🇦🇷', 'CLP': '🇨🇱', 'COP': '🇨🇴',
            'PEN': '🇵🇪', 'PHP': '🇵🇭', 'MYR': '🇲🇾', 'TWD': '🇹🇼'
        };
        return emojiFlags[code] || '🏳️';
    }

    toggle() {
        if (this.isOpen) this.close();
        else this.open();
    }

    open() {
        this.isOpen = true;
        this.dropdown.classList.add('active');
        this.display.classList.add('active');
        this.searchInput.focus(); // RESTORED
        this.searchInput.value = '';
        this.renderList();
    }

    close() {
        this.isOpen = false;
        this.dropdown.classList.remove('active');
        this.display.classList.remove('active');
    }

    renderList() {
        const query = (this.searchInput.value || '').toLowerCase();
        const filtered = this.dataSource.filter(c => 
            c.code.toLowerCase().includes(query) || 
            c.name.toLowerCase().includes(query)
        );

        this.list.innerHTML = '';
        if (filtered.length === 0) {
            this.list.innerHTML = '<div style="padding: 20px; text-align: center; color: #666;">No currencies found</div>';
            return;
        }

        filtered.forEach(curr => {
            const item = document.createElement('div');
            item.className = 'currency-item' + (curr.code === this.value ? ' selected' : '');
            item.style.cssText = `
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 12px 14px;
                cursor: pointer;
                transition: background 0.2s;
            `;
            item.innerHTML = `
                <span class="item-flag" style="font-size: 20px;">${this.getIcon(curr.code)}</span>
                <div class="item-info" style="display: flex; flex-direction: column; flex-grow: 1;">
                    <span class="item-code" style="font-weight: 700; font-size: 14px; color: #fff;">${curr.code}</span>
                    <span class="item-name" style="font-size: 12px; color: #9aa0a6;">${curr.name}</span>
                </div>
                ${curr.code === this.value ? '<span style="color: #8b5cf6;">✓</span>' : ''}
            `;
            item.onclick = (e) => {
                e.stopPropagation();
                this.select(curr.code);
            };
            this.list.appendChild(item);
        });
    }

    select(code) {
        this.value = code;
        this.input.value = code;
        this.updateDisplay();
        this.close();
        
        const event = new Event('change', { bubbles: true });
        this.input.dispatchEvent(event);

        if (this.options.onChange) this.options.onChange(code);
    }
}

function showSelectorError(msg) {
    const errDiv = document.createElement('div');
    errDiv.style.cssText = 'position:fixed; top:10px; right:10px; background:red; color:white; padding:10px; z-index:99999; border-radius:5px; font-size:12px;';
    errDiv.textContent = 'Selector Error: ' + msg;
    document.body.appendChild(errDiv);
}

// Global initialization helper
function initCurrencySelectors() {
    const selects = document.querySelectorAll('select.currency-select');
    if (selects.length > 0) {
        selects.forEach(select => {
            if (!select.dataset.selectorInitialized) {
                new CurrencySelector(select);
                select.dataset.selectorInitialized = 'true';
            }
        });
    }
}

// Critical Auto-run
if (document.readyState === 'complete') {
    initCurrencySelectors();
} else {
    window.addEventListener('load', initCurrencySelectors);
    document.addEventListener('DOMContentLoaded', initCurrencySelectors);
}
