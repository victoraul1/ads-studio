(() => {
    'use strict';

    const productionStyles = [
        { id: 'cinematic', name: 'Live-Action & Cinematic', filter: 'Cinematic', description: 'Realistic worlds. Dramatic light. Stories that feel like cinema.', sample: 'lumera' },
        { id: 'mascot', name: 'Character & Mascot', filter: 'Character & Mascot', description: 'Memorable personalities that give your brand a voice of its own.', sample: 'pawly' },
        { id: 'animated', name: 'Animated & Cartoon', filter: 'Animated & Cartoon', description: 'Playful worlds and expressive stories, brought to life in 2D and 3D.', sample: 'azura' },
        { id: 'motion', name: 'Motion Graphics', filter: 'Motion Graphics', description: 'Bold typography, graphic rhythm, and products in the spotlight.', sample: 'savora' },
    ];

    const brands = [
        { id: 'lumera', name: 'LUMERA', industry: 'Skincare', product: 'Premium moisturizing facial cream', color: '#e7c7a9', dark: '#64503d', line: ['A little ritual.', 'A daily glow.'], concepts: [
            ['The daily ritual', 'A woman applies moisturizer in a beautifully illuminated bathroom, captured with a luxury skincare aesthetic.', 30],
            ['Meet your glow guide', 'A charming skincare mascot introduces the benefits of a daily skincare routine.', 15],
            ['A brighter routine', 'A colorful animated story follows a character discovering a daily skincare routine.', 30],
            ['Skincare in motion', 'Elegant product imagery, animated ingredients, and typography introduce the facial cream.', 15],
        ] },
        { id: 'renova', name: 'RENOVA', industry: 'Home Remodeling', product: 'Kitchen and bathroom remodeling', color: '#bdc9aa', dark: '#3c5146', line: ['Same space.', 'New possibilities.'], concepts: [
            ['Room for a new beginning', 'An outdated kitchen transforms into a luxurious modern space in a dramatic cinematic reveal.', 45],
            ['Your not-so-ordinary contractor', 'A humorous puppet contractor explains how a kitchen can be completely transformed.', 30],
            ['Imagine coming home', 'An animated family dreams up a kitchen and bathroom renovation for their home.', 30],
            ['A fresh perspective', 'Before-and-after layouts, service highlights, and graphic transitions tell the renovation story.', 15],
        ] },
        { id: 'savora', name: 'SAVORA', industry: 'Fintech', product: 'Personal finance and savings application', color: '#c6b8f3', dark: '#4d3d73', line: ['Small steps.', 'Bigger plans.'], concepts: [
            ['A moment of clarity', 'A young professional organizes personal finances using a modern smartphone app.', 30],
            ['Meet your money buddy', 'A friendly digital mascot explains the importance of organizing personal finances.', 15],
            ['The everyday balance', 'An animated character learns to manage everyday expenses and plan for savings.', 30],
            ['Your money, in perspective', 'Animated app interfaces bring expense categories, savings goals, and financial dashboards into focus.', 15],
        ] },
        { id: 'pawly', name: 'PAWLY', industry: 'Pet Products', product: 'Premium dog food', color: '#f6bc75', dark: '#75432a', line: ['Big love.', 'Happy tails.'], concepts: [
            ['Their favorite person', 'An emotional commercial explores the everyday relationship between a dog and its owner.', 45],
            ['A word from your best friend', 'A funny talking dog introduces premium dog food with personality and humor.', 30],
            ['The great bowl adventure', 'An energetic cartoon dog sets off on a colorful, playful adventure.', 30],
            ['Goodness, frame by frame', 'Product packaging and ingredient illustrations introduce the food through animated graphic highlights.', 15],
        ] },
        { id: 'azura', name: 'AZURA', industry: 'Hospitality', product: 'Luxury boutique hotel', color: '#9bcbd1', dark: '#285460', line: ['Stay a little.', 'Feel a world away.'], concepts: [
            ['Somewhere extraordinary', 'Aerial views of a beachfront hotel lead into elegant rooms, dining spaces, and tranquil pools.', 45],
            ['Your stay, with character', 'A charming concierge puppet introduces the boutique hotel and its amenities.', 30],
            ['A postcard kind of day', 'An animated couple experiences their dream vacation in a colorful coastal world.', 30],
            ['Your next escape', 'Hotel imagery, room features, and booking-themed graphics introduce a boutique getaway.', 15],
        ] },
    ];

    // Add local paths or HTTPS URLs to each concept's videoSrc and thumbnailSrc.
    // Example: media['lumera-cinematic'] = { videoSrc: 'videos/lumera.mp4',
    // thumbnailSrc: 'images/lumera.jpg', captionsSrc: 'captions/lumera.vtt' }.
    // Use a WebVTT caption file for videos with dialogue; all fields are optional.
    const media = {
        'lumera-cinematic': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'lumera-mascot': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'lumera-animated': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'lumera-motion': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'renova-cinematic': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'renova-mascot': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'renova-animated': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'renova-motion': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'savora-cinematic': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'savora-mascot': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'savora-animated': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'savora-motion': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'pawly-cinematic': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'pawly-mascot': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'pawly-animated': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'pawly-motion': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'azura-cinematic': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'azura-mascot': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'azura-animated': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
        'azura-motion': { videoSrc: '', thumbnailSrc: '', captionsSrc: '' },
    };

    const commercials = brands.flatMap(brand => productionStyles.map((style, index) => ({
        id: `${brand.id}-${style.id}`, brand, style,
        title: brand.concepts[index][0], description: brand.concepts[index][1],
        duration: brand.concepts[index][2], aspectRatio: '9:16',
        ...media[`${brand.id}-${style.id}`],
    })));

    const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
    const findBrand = id => brands.find(brand => brand.id === id);
    let illustrationSequence = 0;

    function illustration(brand, styleId, wide = false) {
        const gradientId = `art-${++illustrationSequence}`;
        const animated = styleId === 'animated';
        const background = animated ? brand.color : brand.dark;
        let scene = '';

        if (styleId === 'motion') {
            scene = `<rect width="360" height="640" fill="${brand.color}"/><circle cx="325" cy="100" r="145" fill="none" stroke="${brand.dark}" stroke-width="2"/><circle cx="325" cy="100" r="105" fill="none" stroke="${brand.dark}" stroke-width="2"/><path d="M-40 490L350 100M-40 555L380 135" stroke="${brand.dark}" stroke-width="50" opacity=".13"/><text x="28" y="62" font-size="18" font-weight="700" letter-spacing="4" fill="${brand.dark}">${brand.name}</text><text x="27" y="238" font-size="47" font-weight="700" letter-spacing="-3" fill="${brand.dark}">${brand.line[0]}</text><text x="27" y="294" font-size="${brand.id === 'azura' || brand.id === 'renova' ? 30 : 43}" font-weight="700" letter-spacing="-2" fill="${brand.dark}">${brand.line[1]}</text><g transform="translate(176 417) rotate(-14)"><rect x="-70" y="-65" width="140" height="140" rx="28" fill="${brand.dark}"/><path d="M-30 36L35-30M-27-30H35V32" stroke="${brand.color}" stroke-width="12" fill="none"/></g><text x="28" y="565" fill="${brand.dark}" font-size="9" letter-spacing="3">TYPE / FORM / MOVEMENT</text>`;
        } else if (styleId === 'mascot') {
            const dog = brand.id === 'pawly';
            scene = `<circle cx="180" cy="300" r="160" fill="${brand.color}" opacity=".35"/><ellipse cx="180" cy="528" rx="100" ry="15" fill="${brand.dark}" opacity=".3"/><path d="M111 383Q45 365 51 305M249 383Q311 360 308 310" fill="none" stroke="${brand.color}" stroke-width="27" stroke-linecap="round"/><path d="M145 458L134 515M215 458L227 515" stroke="${brand.color}" stroke-width="32" stroke-linecap="round"/><ellipse cx="180" cy="370" rx="83" ry="111" fill="url(#${gradientId}-object)"/>${dog ? '<ellipse cx="105" cy="244" rx="41" ry="77" fill="#704028" transform="rotate(18 105 244)"/><ellipse cx="255" cy="244" rx="41" ry="77" fill="#704028" transform="rotate(-18 255 244)"/>' : `<path d="M153 173Q157 128 210 146Q197 184 172 180" fill="${brand.color}"/>`}<ellipse cx="180" cy="255" rx="88" ry="87" fill="url(#${gradientId}-object)"/><ellipse cx="151" cy="243" rx="21" ry="27" fill="#fffbee"/><ellipse cx="210" cy="243" rx="21" ry="27" fill="#fffbee"/><ellipse cx="157" cy="245" rx="9" ry="14" fill="#26251f"/><ellipse cx="204" cy="245" rx="9" ry="14" fill="#26251f"/><circle cx="159" cy="240" r="3" fill="white"/><circle cx="206" cy="240" r="3" fill="white"/>${dog ? '<ellipse cx="180" cy="282" rx="42" ry="27" fill="#ffe9c2"/><path d="M167 271Q180 260 193 271Q190 288 180 288Q170 286 167 271" fill="#3f2e23"/>' : '<ellipse cx="130" cy="277" rx="16" ry="8" fill="#f8998d" opacity=".6"/><ellipse cx="230" cy="277" rx="16" ry="8" fill="#f8998d" opacity=".6"/>'}<path d="M158 300Q180 326 202 300" stroke="#503c32" stroke-width="6" fill="none" stroke-linecap="round"/><rect x="121" y="358" width="118" height="73" rx="18" fill="${brand.dark}"/><text x="180" y="402" text-anchor="middle" fill="${brand.color}" font-size="18" font-weight="700">${brand.name}</text><text x="180" y="91" text-anchor="middle" fill="#fff9e9" font-size="16" letter-spacing="3">A LITTLE PERSONALITY.</text>`;
        } else if (brand.id === 'lumera') {
            scene = `<path d="M0 0H210L0 450Z" fill="#ffe9ce" opacity=".25"/><path d="M235 0H310L0 570V430Z" fill="#fff5de" opacity=".17"/><ellipse cx="195" cy="493" rx="126" ry="25" fill="#332d21" opacity=".3"/><path d="M50 430Q-20 360 35 285Q83 353 50 430M59 389Q69 300 116 293Q112 377 59 389" fill="#707c53"/><rect x="83" y="351" width="206" height="124" rx="22" fill="url(#${gradientId}-object)"/><ellipse cx="186" cy="356" rx="103" ry="28" fill="#eee1c8"/><rect x="81" y="330" width="210" height="28" rx="9" fill="#c2ab83"/><ellipse cx="186" cy="330" rx="105" ry="24" fill="#edddba"/><ellipse cx="186" cy="329" rx="86" ry="17" fill="none" stroke="#b8a27d"/><text x="186" y="408" fill="#6a5439" text-anchor="middle" font-size="22" font-family="Georgia,serif" letter-spacing="6">LUMERA</text><text x="186" y="434" fill="#766144" text-anchor="middle" font-size="7" letter-spacing="2">DAILY MOISTURE / FACIAL CREAM</text><text x="180" y="142" fill="#fff8e8" text-anchor="middle" font-size="34" font-family="Georgia,serif">A daily ritual.</text><text x="180" y="171" fill="#fff8e8" text-anchor="middle" font-size="10" letter-spacing="3">A MOMENT FOR YOU</text>`;
        } else if (brand.id === 'renova') {
            scene = `<rect x="30" y="130" width="300" height="370" fill="#c2c3a8"/><rect x="54" y="154" width="125" height="204" fill="#748f79"/><path d="M116 155V357M54 251H180" stroke="#e1dbc3" stroke-width="8"/><path d="M70 347L165 165" stroke="#d8e1b5" stroke-width="45" opacity=".25"/><rect x="201" y="158" width="105" height="130" fill="#7b7f63"/><path d="M254 158V288" stroke="#a6ad86" stroke-width="2"/><rect x="42" y="374" width="274" height="126" fill="#8c8064"/><path d="M112 380V500M181 380V500M250 380V500" stroke="#635e4c" stroke-width="2"/><rect x="38" y="363" width="282" height="18" fill="#e9dfca"/><path d="M159 362V331Q159 312 179 323" fill="none" stroke="#b19c6e" stroke-width="6"/><rect x="104" y="432" width="229" height="89" fill="#aaae8d"/><path d="M94 426H343L322 414H122Z" fill="#f6ecd5"/><path d="M137 0V128M269 0V128" stroke="#282c23" stroke-width="3"/><path d="M110 145Q137 90 164 145M242 145Q269 90 296 145" fill="#c5b58e"/><text x="180" y="578" fill="#f9f4df" text-anchor="middle" font-size="29" font-weight="700" letter-spacing="-1">Room to reimagine.</text>`;
        } else if (brand.id === 'savora') {
            scene = `<circle cx="280" cy="180" r="120" fill="#a696d8" opacity=".3"/><circle cx="40" cy="470" r="150" fill="#9380bf" opacity=".3"/><g transform="rotate(-10 180 340)"><rect x="81" y="132" width="198" height="390" rx="29" fill="#26242f" stroke="#9b90b5" stroke-width="4"/><rect x="92" y="144" width="176" height="365" rx="22" fill="#f3eef9"/><rect x="146" y="151" width="69" height="13" rx="7" fill="#292733"/><text x="109" y="204" font-size="20" font-weight="700" fill="#4c3d70">savora ↗</text><text x="109" y="235" font-size="9" fill="#766b8c">A LITTLE MORE CLARITY.</text><rect x="106" y="258" width="147" height="104" rx="12" fill="#cbbbec"/><text x="120" y="283" fill="#51406d" font-size="11">Your savings goals</text><path d="M122 335L149 319L173 325L199 298L236 288" fill="none" stroke="#604688" stroke-width="4"/><rect x="106" y="377" width="147" height="47" rx="9" fill="#e5dfee"/><circle cx="126" cy="400" r="10" fill="#bcacd9"/><text x="146" y="404" font-size="10" fill="#5c4b73">Everyday essentials</text><rect x="106" y="437" width="147" height="47" rx="9" fill="#e5dfee"/><circle cx="126" cy="460" r="10" fill="#b1c69a"/><text x="146" y="464" font-size="10" fill="#5c4b73">Future adventures</text></g><text x="180" y="585" text-anchor="middle" font-size="12" letter-spacing="3" fill="#f3edff">MAKE ROOM FOR YOUR PLANS.</text>`;
        } else if (brand.id === 'pawly') {
            scene = `<circle cx="290" cy="135" r="61" fill="#ffe3a0" opacity=".7"/><path d="M0 427Q150 365 360 422V640H0Z" fill="#8e8e59"/><path d="M0 482Q160 411 360 487V640H0Z" fill="#68764b"/><ellipse cx="179" cy="510" rx="104" ry="21" fill="#34462e" opacity=".4"/><path d="M241 409Q314 358 283 327" fill="none" stroke="#ce9961" stroke-width="27" stroke-linecap="round"/><ellipse cx="186" cy="415" rx="73" ry="81" fill="#e4b074"/><path d="M141 433L133 497M215 433L225 497" stroke="#edc18b" stroke-width="28" stroke-linecap="round"/><ellipse cx="111" cy="288" rx="31" ry="63" fill="#8d5737" transform="rotate(15 111 288)"/><ellipse cx="244" cy="288" rx="31" ry="63" fill="#8d5737" transform="rotate(-15 244 288)"/><ellipse cx="179" cy="305" rx="76" ry="78" fill="#e7b77d"/><ellipse cx="151" cy="293" rx="9" ry="12" fill="#2f2c24"/><ellipse cx="207" cy="293" rx="9" ry="12" fill="#2f2c24"/><ellipse cx="179" cy="329" rx="36" ry="26" fill="#f4d6ac"/><ellipse cx="179" cy="318" rx="14" ry="10" fill="#3f3025"/><path d="M165 343Q179 365 193 343" fill="#a4645b"/><path d="M126 365Q180 388 232 365" stroke="#ba4e3b" stroke-width="13" fill="none"/><circle cx="181" cy="386" r="10" fill="#f1d284"/><text x="32" y="135" font-size="54" font-weight="700" letter-spacing="-3" fill="#fff2d9">Big love.</text><text x="32" y="176" font-size="27" fill="#fff2d9">Happy tails.</text>`;
        } else {
            scene = `<rect y="235" width="360" height="405" fill="#87c5c6"/><circle cx="279" cy="119" r="46" fill="#f1d7aa"/><path d="M0 283Q180 260 360 283" fill="none" stroke="#d7e9de" stroke-width="3"/><rect x="23" y="168" width="211" height="223" fill="#e4d8bd"/><rect x="40" y="190" width="45" height="68" fill="#607c76"/><rect x="108" y="190" width="45" height="68" fill="#607c76"/><rect x="176" y="190" width="40" height="68" fill="#607c76"/><path d="M40 391V324Q40 285 77 285Q114 285 114 324V391M144 391V324Q144 285 181 285Q218 285 218 324V391" fill="#647c71"/><path d="M0 389H360V640H0Z" fill="#e4d6b7"/><path d="M62 416H283L360 640H0Z" fill="#58a6b1"/><path d="M78 433H267L329 622H23Z" stroke="#b3e7df" fill="none" stroke-width="2"/><path d="M290 350Q277 240 292 170" stroke="#635e42" stroke-width="9" fill="none"/><path d="M291 181Q210 109 209 176Q249 163 291 181M291 181Q332 104 360 158Q321 154 291 181M291 181Q302 112 263 104Q273 137 291 181" fill="#4d7764"/><text x="180" y="85" text-anchor="middle" fill="#f9f6e8" font-size="27" font-family="Georgia,serif" letter-spacing="8">AZURA</text><text x="180" y="567" text-anchor="middle" fill="#fffaf0" font-size="21" font-family="Georgia,serif">A world away.</text>`;
        }

        if (animated && brand.id !== 'pawly') {
            const character = (x, y, scale, shirt) => `<g transform="translate(${x} ${y}) scale(${scale})" stroke="${brand.dark}" stroke-width="4" stroke-linejoin="round"><path d="M-26 103L-30 180M26 103L32 180" stroke-width="19"/><path d="M-39 28L-64 83M39 28L65-12" fill="none" stroke="#e7a879" stroke-width="16" stroke-linecap="round"/><path d="M-33 15Q0 3 33 15L44 113H-44Z" fill="${shirt}"/><path d="M-39-26Q-43-90 3-91Q49-91 40-22Z" fill="${brand.dark}"/><ellipse cy="-32" rx="34" ry="42" fill="#efb98d"/><path d="M-33-48Q-5-47 8-74Q23-48 34-48L26-77L-23-78Z" fill="${brand.dark}"/><path d="M-13-33V-28M13-33V-28" stroke-linecap="round"/><path d="M-10-10Q0 2 10-10" fill="none" stroke-width="3"/><path d="M-30 180H-44M32 180H46" stroke-width="12" stroke-linecap="round"/></g>`;
            const group = brand.id === 'renova' || brand.id === 'azura';
            scene = `<rect width="360" height="640" fill="${brand.color}"/><g opacity=".2">${scene}</g><path d="M0 502Q170 448 360 507V640H0Z" fill="${brand.dark}" opacity=".16"/><rect x="32" y="101" width="296" height="101" rx="25" fill="#fff7e7" stroke="${brand.dark}" stroke-width="3"/><path d="M83 202L72 225L118 202" fill="#fff7e7" stroke="${brand.dark}" stroke-width="3"/><text x="180" y="145" text-anchor="middle" fill="${brand.dark}" font-size="22" font-weight="700">${brand.line[0]}</text><text x="180" y="177" text-anchor="middle" fill="${brand.dark}" font-size="20">${brand.line[1]}</text>${group ? character(112, 363, .88, '#faf0cd') + character(248, 363, .88, '#db8e73') : character(180, 351, 1.1, '#fff1cd')}${brand.id === 'renova' ? character(179, 443, .48, '#d9e993') : ''}<text x="180" y="597" text-anchor="middle" font-size="16" font-weight="700" letter-spacing="5" fill="${brand.dark}">${brand.name}</text>`;
        }

        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${wide ? '0 100 360 230' : '0 0 360 640'}" preserveAspectRatio="xMidYMid slice" role="img" aria-label="${escapeHtml(`${brand.name} ${productionStyles.find(style => style.id === styleId).name} — illustrated thumbnail placeholder`)}"><defs><linearGradient id="${gradientId}-background" x1="0" y1="1" x2="1" y2="0"><stop stop-color="${background}"/><stop offset="1" stop-color="${brand.color}"/></linearGradient><linearGradient id="${gradientId}-object"><stop stop-color="${brand.color}"/><stop offset=".48" stop-color="#fff4d9"/><stop offset="1" stop-color="${brand.color}"/></linearGradient></defs><rect width="360" height="640" fill="url(#${gradientId}-background)"/>${scene}${animated ? `<path d="M25 35L45 48L30 66M314 539L334 554L317 575" stroke="${brand.dark}" stroke-width="3" fill="none"/><circle cx="310" cy="375" r="10" fill="none" stroke="${brand.dark}" stroke-width="3"/>` : ''}</svg>`;
    }

    function thumbnailMarkup(commercial) {
        const image = commercial.thumbnailSrc
            ? `<img src="${escapeHtml(commercial.thumbnailSrc)}" alt="${escapeHtml(`${commercial.brand.name}: ${commercial.title}`)}" loading="lazy" width="360" height="640">`
            : illustration(commercial.brand, commercial.style.id);
        return `<div class="thumbnail">${image}<span class="concept-tag">CONCEPT AD</span><span class="thumbnail-play" aria-hidden="true">▶</span>${commercial.thumbnailSrc ? '' : '<span class="placeholder-tag">THUMBNAIL PLACEHOLDER</span>'}<span class="duration-tag">${commercial.duration}s · ${commercial.aspectRatio}</span></div>`;
    }

    function cardMarkup(commercial, comparison = false) {
        return `<article class="commercial-card ${comparison ? 'comparison-card' : ''}">${comparison ? `<h4 class="comparison-style"><span>0${productionStyles.indexOf(commercial.style) + 1}</span>${escapeHtml(commercial.style.filter)}</h4>` : ''}${thumbnailMarkup(commercial)}${comparison ? '' : `<div class="card-heading"><h3>${commercial.brand.name}</h3><span class="industry-label">${commercial.brand.industry}</span></div><p class="style-name">${escapeHtml(commercial.style.name)}</p>`}<p class="card-description">${escapeHtml(commercial.description)}</p><button class="watch-button" type="button" data-watch="${commercial.id}" aria-label="Watch Commercial: ${escapeHtml(`${commercial.brand.name}, ${commercial.style.name}`)}">Watch Commercial <span aria-hidden="true">↗</span></button></article>`;
    }

    const styleFilters = document.getElementById('style-filters');
    const industryFilter = document.getElementById('industry-filter');
    const portfolioGrid = document.getElementById('portfolio-grid');
    let selectedStyle = 'all';
    let activeCommercial = null;

    document.getElementById('style-grid').innerHTML = productionStyles.map((style, index) => `<article class="style-card"><div class="style-visual">${illustration(findBrand(style.sample), style.id, true)}<span class="visual-label">0${index + 1} / PLACEHOLDER</span></div><div class="style-content"><h3>${escapeHtml(style.name)}</h3><p>${style.description}</p><a href="#portfolio" data-explore="${style.id}" aria-label="Explore ${escapeHtml(style.name)}">Explore style <span aria-hidden="true">↗</span></a></div></article>`).join('');

    const heroScenes = [ ['hero-cinematic', 'lumera', 'cinematic', '01 / CINEMATIC'], ['hero-mascot', 'pawly', 'mascot', '02 / CHARACTER'], ['hero-motion', 'savora', 'motion', '04 / MOTION'] ];
    heroScenes.forEach(([elementId, brandId, styleId, label]) => {
        document.getElementById(elementId).innerHTML = `${illustration(findBrand(brandId), styleId)}<span class="frame-tag">${label}<span aria-hidden="true">↗</span></span>`;
    });

    styleFilters.innerHTML = [{ id: 'all', filter: 'All Styles' }, ...productionStyles].map(style => `<button type="button" data-style="${style.id}" aria-pressed="${style.id === 'all'}" aria-controls="portfolio-grid">${escapeHtml(style.filter)}</button>`).join('');
    brands.forEach(brand => industryFilter.add(new Option(brand.industry, brand.industry)));

    function renderPortfolio() {
        const filtered = commercials.filter(commercial => (selectedStyle === 'all' || commercial.style.id === selectedStyle) && (industryFilter.value === 'all' || commercial.brand.industry === industryFilter.value));
        portfolioGrid.innerHTML = filtered.map(commercial => cardMarkup(commercial)).join('');
        document.getElementById('result-count').textContent = `Showing ${filtered.length} of ${commercials.length} concepts`;
        styleFilters.querySelectorAll('button').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.style === selectedStyle)));
    }

    function selectComparison(brandId) {
        const brand = findBrand(brandId);
        document.querySelectorAll('[data-brand]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.brand === brandId)));
        document.getElementById('comparison-brand').textContent = brand.name;
        document.getElementById('comparison-product').textContent = `${brand.industry} · ${brand.product}`;
        document.getElementById('comparison-grid').innerHTML = commercials.filter(commercial => commercial.brand.id === brandId).map(commercial => cardMarkup(commercial, true)).join('');
    }

    document.getElementById('brand-options').innerHTML = brands.map(brand => `<button type="button" data-brand="${brand.id}" aria-pressed="false" aria-controls="comparison-grid">${brand.name}</button>`).join('');
    industryFilter.addEventListener('change', renderPortfolio);
    styleFilters.addEventListener('click', event => {
        const button = event.target.closest('[data-style]');
        if (!button) { return; }
        selectedStyle = button.dataset.style;
        renderPortfolio();
    });
    document.getElementById('reset-filters').addEventListener('click', () => {
        selectedStyle = 'all';
        industryFilter.value = 'all';
        renderPortfolio();
    });

    const commercialDialog = document.getElementById('commercial-dialog');
    const commercialMedia = document.getElementById('commercial-media');
    const commercialStatus = document.getElementById('commercial-status');

    function openCommercial(commercialId) {
        activeCommercial = commercials.find(commercial => commercial.id === commercialId);
        const commercial = activeCommercial;
        document.getElementById('commercial-title').textContent = `${commercial.brand.name} / ${commercial.title}`;
        document.getElementById('commercial-style').textContent = commercial.style.name;
        document.getElementById('commercial-description').textContent = commercial.description;
        document.getElementById('commercial-meta').textContent = `${commercial.brand.industry} · Suggested duration: ${commercial.duration} seconds · ${commercial.aspectRatio}`;
        commercialStatus.hidden = false;

        if (commercial.videoSrc) {
            const video = document.createElement('video');
            video.controls = true;
            video.playsInline = true;
            video.preload = 'metadata';
            video.setAttribute('aria-label', `${commercial.brand.name}: ${commercial.title}`);
            if (commercial.thumbnailSrc) { video.poster = commercial.thumbnailSrc; }
            if (commercial.captionsSrc) {
                const track = document.createElement('track');
                track.kind = 'captions';
                track.label = 'English';
                track.srclang = 'en';
                track.src = commercial.captionsSrc;
                track.default = true;
                video.append(track);
            }
            video.addEventListener('error', () => {
                commercialStatus.hidden = false;
                commercialStatus.textContent = 'This video could not be loaded. Please try again later. You can still explore the concept and compare its creative styles.';
            });
            video.src = commercial.videoSrc;
            commercialMedia.replaceChildren(video);
            commercialStatus.textContent = 'Fictional spec commercial. Use the player controls to watch.';
        } else {
            commercialMedia.innerHTML = illustration(commercial.brand, commercial.style.id);
            commercialStatus.textContent = 'Video placeholder — this is a creative concept, not a finished commercial. The illustration shows a visual direction; no video is available yet.';
        }
        commercialDialog.showModal();
    }

    document.addEventListener('click', event => {
        const watchButton = event.target.closest('[data-watch]');
        if (watchButton) { openCommercial(watchButton.dataset.watch); }
        const exploreLink = event.target.closest('[data-explore]');
        if (exploreLink) {
            selectedStyle = exploreLink.dataset.explore;
            industryFilter.value = 'all';
            renderPortfolio();
        }
        const brandButton = event.target.closest('[data-brand]');
        if (brandButton) { selectComparison(brandButton.dataset.brand); }
        const closeButton = event.target.closest('[data-close]');
        if (closeButton) { closeButton.closest('dialog').close(); }
    });

    document.querySelectorAll('dialog').forEach(dialog => {
        dialog.addEventListener('click', event => {
            const bounds = dialog.getBoundingClientRect();
            if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) { dialog.close(); }
        });
    });
    commercialDialog.addEventListener('close', () => {
        const video = commercialMedia.querySelector('video');
        if (video) {
            video.pause();
            video.removeAttribute('src');
            video.load();
        }
        commercialMedia.replaceChildren();
    });
    document.getElementById('compare-this-brand').addEventListener('click', () => {
        const brandId = activeCommercial.brand.id;
        selectComparison(brandId);
        commercialDialog.close();
        const selectedButton = document.querySelector(`[data-brand="${brandId}"]`);
        selectedButton.focus({ preventScroll: true });
        document.getElementById('compare').scrollIntoView();
    });

    const briefDialog = document.getElementById('brief-dialog');
    document.getElementById('open-brief').addEventListener('click', () => briefDialog.showModal());
    document.getElementById('brief-form').addEventListener('submit', event => {
        event.preventDefault();
        const form = event.currentTarget;
        const brandInput = form.elements.brand;
        const ideaInput = form.elements.idea;
        if (!brandInput.value.trim() || !ideaInput.value.trim()) {
            document.getElementById('brief-status').textContent = 'Please add your brand name and a short description of your idea.';
            (!brandInput.value.trim() ? brandInput : ideaInput).focus();
            return;
        }
        const content = `CREATIVE VIDEO PROJECT BRIEF\n\nBrand: ${brandInput.value.trim()}\nCreative direction: ${form.elements.style.value}\n\nThe idea:\n${ideaInput.value.trim()}\n\nPrepared locally. This brief has not been sent to the studio.\n`;
        const url = URL.createObjectURL(new Blob([content], { type: 'text/plain;charset=utf-8' }));
        const downloadLink = document.createElement('a');
        downloadLink.href = url;
        downloadLink.download = 'creative-video-brief.txt';
        document.body.append(downloadLink);
        downloadLink.click();
        downloadLink.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        document.getElementById('brief-status').textContent = 'Your brief is ready to download. Save it and share it with the studio; nothing has been sent.';
    });

    renderPortfolio();
    selectComparison('lumera');
})();
