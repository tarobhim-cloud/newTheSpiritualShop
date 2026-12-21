/**
 * Drik-style panchang for Lucknow, calculated in the browser.
 * Sun and Moon positions use the main periodic terms from Meeus, "Astronomical Algorithms";
 * ayanamsa is Lahiri. Timings are normally within a few minutes of printed panchangs.
 */
(function (root) {
  'use strict';
  var LAT = 26.8467, LON = 80.9462, IST = 5.5 / 24, RAD = Math.PI / 180;
  var sin = function (d) { return Math.sin(d * RAD); }, cos = function (d) { return Math.cos(d * RAD); };
  var norm = function (d) { return ((d % 360) + 360) % 360; };

  var VAAR = ['Ravivar', 'Somvar', 'Mangalvar', 'Budhvar', 'Guruvar', 'Shukravar', 'Shanivar'];
  var TITHI = ['Pratipada', 'Dwitiya', 'Tritiya', 'Chaturthi', 'Panchami', 'Shashthi', 'Saptami', 'Ashtami', 'Navami', 'Dashami', 'Ekadashi', 'Dwadashi', 'Trayodashi', 'Chaturdashi'];
  var TITHI_HI = ['प्रतिपदा', 'द्वितीया', 'तृतीया', 'चतुर्थी', 'पंचमी', 'षष्ठी', 'सप्तमी', 'अष्टमी', 'नवमी', 'दशमी', 'एकादशी', 'द्वादशी', 'त्रयोदशी', 'चतुर्दशी'];
  var NAK = ['Ashwini', 'Bharani', 'Krittika', 'Rohini', 'Mrigashira', 'Ardra', 'Punarvasu', 'Pushya', 'Ashlesha', 'Magha', 'Purva Phalguni', 'Uttara Phalguni', 'Hasta', 'Chitra', 'Swati', 'Vishakha', 'Anuradha', 'Jyeshtha', 'Mula', 'Purva Ashadha', 'Uttara Ashadha', 'Shravana', 'Dhanishtha', 'Shatabhisha', 'Purva Bhadrapada', 'Uttara Bhadrapada', 'Revati'];
  var YOG = ['Vishkambha', 'Priti', 'Ayushman', 'Saubhagya', 'Shobhana', 'Atiganda', 'Sukarma', 'Dhriti', 'Shula', 'Ganda', 'Vriddhi', 'Dhruva', 'Vyaghata', 'Harshana', 'Vajra', 'Siddhi', 'Vyatipata', 'Variyana', 'Parigha', 'Shiva', 'Siddha', 'Sadhya', 'Shubha', 'Shukla', 'Brahma', 'Indra', 'Vaidhriti'];
  var KARAN = ['Bava', 'Balava', 'Kaulava', 'Taitila', 'Gara', 'Vanija', 'Vishti (Bhadra)'];
  var MAAS = ['Chaitra', 'Vaishakha', 'Jyeshtha', 'Ashadha', 'Shravana', 'Bhadrapada', 'Ashwina', 'Kartika', 'Margashirsha', 'Pausha', 'Magha', 'Phalguna'];
  var RASHI = ['Mesh', 'Vrishabh', 'Mithun', 'Kark', 'Simha', 'Kanya', 'Tula', 'Vrishchik', 'Dhanu', 'Makar', 'Kumbh', 'Meen'];

  function T(jd) { return (jd + 69.2 / 86400 - 2451545) / 36525; } // UT to dynamical time
  function nutation(t) { return -0.00478 * sin(125.04 - 1934.136 * t); }

  function sun(jd) {
    var t = T(jd), M = 357.52911 + 35999.05029 * t;
    var L = 280.46646 + 36000.76983 * t + 0.0003032 * t * t;
    var C = (1.914602 - 0.004817 * t) * sin(M) + (0.019993 - 0.000101 * t) * sin(2 * M) + 0.000289 * sin(3 * M);
    return norm(L + C - 0.00569 + nutation(t));
  }
  // [D, M, M', F, coefficient in 1e-6 degrees]
  var MOON = [[0,0,1,0,6288774],[2,0,-1,0,1274027],[2,0,0,0,658314],[0,0,2,0,213618],[0,1,0,0,-185116],[0,0,0,2,-114332],[2,0,-2,0,58793],[2,-1,-1,0,57066],[2,0,1,0,53322],[2,-1,0,0,45758],[0,1,-1,0,-40923],[1,0,0,0,-34720],[0,1,1,0,-30383],[2,0,0,-2,15327],[0,0,1,2,-12528],[0,0,1,-2,10980],[4,0,-1,0,10675],[0,0,3,0,10034],[4,0,-2,0,8548],[2,1,-1,0,-7888],[2,1,0,0,-6766],[1,0,-1,0,-5163],[1,1,0,0,4987],[2,-1,1,0,4036],[2,0,2,0,3994],[4,0,0,0,3861],[2,0,-3,0,3665],[0,1,-2,0,-2689],[2,0,-1,2,-2602],[2,-1,-2,0,2390],[1,0,1,0,-2348],[2,-2,0,0,2236],[0,1,2,0,-2120],[0,2,0,0,-2069],[2,-2,-1,0,2048],[2,0,1,-2,-1773],[2,0,0,2,-1595],[4,-1,-1,0,1215],[0,0,2,2,-1110],[3,0,-1,0,-892],[2,1,1,0,-810],[4,-1,-2,0,759],[0,2,-1,0,-713],[2,2,-1,0,-700],[2,1,-2,0,691],[2,-1,0,-2,596],[4,0,1,0,549],[0,0,4,0,537],[4,-1,0,0,520],[1,0,-2,0,-487]];
  function moon(jd) {
    var t = T(jd);
    var L = 218.3164477 + 481267.88123421 * t - 0.0015786 * t * t, D = 297.8501921 + 445267.1114034 * t - 0.0018819 * t * t;
    var M = 357.5291092 + 35999.0502909 * t, Mp = 134.9633964 + 477198.8675055 * t + 0.0087414 * t * t, F = 93.272095 + 483202.0175233 * t - 0.0036539 * t * t;
    var E = 1 - 0.002516 * t, s = 0;
    for (var i = 0; i < MOON.length; i++) { var m = MOON[i]; s += m[4] * Math.pow(E, Math.abs(m[1])) * sin(m[0] * D + m[1] * M + m[2] * Mp + m[3] * F); }
    s += 3958 * sin(119.75 + 131.849 * t) + 1962 * sin(L - F) + 318 * sin(53.09 + 479264.29 * t);
    return norm(L + s / 1e6 + nutation(t));
  }
  function ayanamsa(jd) { var t = T(jd); return 23.85306 + 1.39722 * t + 0.00031 * t * t + nutation(t); }

  var elong = function (jd) { return norm(moon(jd) - sun(jd)); };
  var sidMoon = function (jd) { return norm(moon(jd) - ayanamsa(jd)); };
  var sidSun = function (jd) { return norm(sun(jd) - ayanamsa(jd)); };
  var yogAng = function (jd) { return norm(sidMoon(jd) + sidSun(jd)); };

  /** Time after jd when the growing angle f reaches target. */
  function when(f, target, jd, rate) {
    var t = jd + norm(target - f(jd)) / rate;
    for (var i = 0; i < 8; i++) { var d = norm(target - f(t) + 180) - 180; t += d / rate; if (Math.abs(d) < 1e-5) { break; } }
    return t;
  }

  function midnightUT(y, m, d) { return Date.UTC(y, m, d) / 86400000 + 2440587.5 - IST; } // 00:00 IST as JD
  function sunTime(y, m, d, rise) {
    var jd = midnightUT(y, m, d) + (rise ? 0.25 : 0.75);
    for (var i = 0; i < 4; i++) {
      var t = T(jd), lam = sun(jd), eps = 23.43929 - 0.0130042 * t;
      var dec = Math.asin(sin(eps) * sin(lam)) / RAD, ra = Math.atan2(cos(eps) * sin(lam), cos(lam)) / RAD;
      var gmst = norm(280.46061837 + 360.98564736629 * (jd - 2451545));
      var H = Math.acos((sin(-0.8333) - sin(LAT) * sin(dec)) / (cos(LAT) * cos(dec))) / RAD * (rise ? -1 : 1);
      jd += (norm(H - (gmst + LON - ra) + 180) - 180) / 360.98565;
    }
    return jd;
  }

  /** Clock time in IST. Times on a later date carry that date. */
  function clock(jd, y, m, d) {
    var x = new Date(Math.round((jd + IST - 2440587.5) * 1440) * 60000), h = x.getUTCHours(), mi = x.getUTCMinutes();
    var s = (h % 12 || 12) + ':' + (mi < 10 ? '0' : '') + mi + (h < 12 ? ' AM' : ' PM');
    return x.getUTCDate() === d ? s : s + ', ' + x.getUTCDate() + ' ' + x.toLocaleString('en-IN', { month: 'short', timeZone: 'UTC' });
  }

  function tithiName(i, hi) { return i === 14 ? (hi ? 'पूर्णिमा' : 'Purnima') : i === 29 ? (hi ? 'अमावस्या' : 'Amavasya') : (hi ? TITHI_HI : TITHI)[i % 15]; }

  /** Purnimanta month (North India), with adhik maas. */
  function month(jd, tithi) {
    var start = when(elong, 0, jd - elong(jd) / 12.19 - 1.2, 12.19); // new moon that began this lunar month
    while (start > jd) { start -= 29.53; start = when(elong, 0, start - 1, 12.19); }
    var next = when(elong, 0, start + 27, 12.19);
    var a = Math.floor(sidSun(start) / 30), b = Math.floor(sidSun(next) / 30);
    var adhik = a === b, idx = (a + 1) % 12;
    return adhik ? 'Adhik ' + MAAS[idx] : MAAS[tithi >= 15 ? (idx + 1) % 12 : idx];
  }

  function vrat(sunriseTithi, sunset) {
    var v = [], t = sunriseTithi % 15;
    if (t === 10) { v.push('Ekadashi'); }
    if (sunriseTithi === 14) { v.push('Purnima'); }
    if (sunriseTithi === 29) { v.push('Amavasya'); }
    if (Math.floor(elong(sunset) / 12) % 15 === 12) { v.push('Pradosh vrat'); }
    if (sunriseTithi === 18) { v.push('Sankashti Chaturthi'); }
    if (sunriseTithi === 3) { v.push('Vinayak Chaturthi'); }
    return v;
  }

  /** Panchang at sunrise for a calendar date (month is 0-based). */
  function day(y, m, d) {
    var rise = sunTime(y, m, d, true), set = sunTime(y, m, d, false);
    var el = elong(rise), ti = Math.floor(el / 12), nk = Math.floor(sidMoon(rise) * 27 / 360), yg = Math.floor(yogAng(rise) * 27 / 360), k = Math.floor(el / 6);
    var karan = k === 0 ? 'Kimstughna' : k > 56 ? ['Shakuni', 'Chatushpada', 'Naga'][k - 57] : KARAN[(k - 1) % 7];
    var c = function (jd) { return clock(jd, y, m, d); };
    return {
      y: y, m: m, d: d, weekday: new Date(Date.UTC(y, m, d)).getUTCDay(), vaar: VAAR[new Date(Date.UTC(y, m, d)).getUTCDay()],
      tithiIndex: ti, tithi: tithiName(ti), tithiHi: tithiName(ti, true), tithiEnd: c(when(elong, (ti + 1) * 12 % 360, rise, 12.19)),
      paksha: ti < 15 ? 'Shukla' : 'Krishna', maas: month(rise, ti),
      nakshatra: NAK[nk], nakshatraEnd: c(when(sidMoon, (nk + 1) * 360 / 27 % 360, rise, 13.18)),
      yog: YOG[yg], karan: karan, moonRashi: RASHI[Math.floor(sidMoon(rise) / 30)], moonRashiIndex: Math.floor(sidMoon(rise) / 30),
      sunrise: c(rise), sunset: c(set), vrat: vrat(ti, set)
    };
  }

  /** Today's date in India, wherever the visitor is. */
  function today() { var n = new Date(Date.now() + IST * 86400000); return [n.getUTCFullYear(), n.getUTCMonth(), n.getUTCDate()]; }

  /* General rashifal from the house the Moon is transiting, counted from each rashi. */
  var HOUSE = [
    'Man mein nayi umang rahegi. Apne liye thoda samay nikaalein aur naye kaam ki shuruaat shaant man se karein.',
    'Kharch aur bachat par dhyan dein. Parivar ke saath baat karte samay shabd soch kar chunein.',
    'Himmat aur sampark dono achhe rahenge. Ruka hua phone call ya message aaj kar lein.',
    'Ghar aur maa se judi baatein man mein rahengi. Aaram aur ghar ki saaf-safai se sukoon milega.',
    'Rachnatmak kaam aur bachchon ke saath samay achha lagega. Faisle jaldi mein na lein.',
    'Roz ke kaam nipatane ka din hai. Khaan-paan aur dincharya ka dhyan rakhein, bahas se door rahein.',
    'Saathi aur saajhedaari par dhyan rahega. Doosre ki baat poori sun kar hi jawab dein.',
    'Dheeraj rakhein. Zaroori kaagaz dobara padhein aur naye jokhim aaj taal dein.',
    'Dharm, seekhne aur badon ke aashirwad ka din hai. Mandir darshan ya achhi kitaab man ko sthir karegi.',
    'Kaam par zimmedaari badh sakti hai. Ek samay mein ek kaam karein, mehnat dikhegi.',
    'Doston aur shubhchintakon se sahyog mil sakta hai. Apni yojana kisi bharosemand se share karein.',
    'Thoda aaram aur ekaant chahiye hoga. Kharch sambhaal kar karein aur raat ko dhyan ya jaap karein.'
  ];
  var TIP = ['Subah Surya ko jal arpan karein.', 'Shivling par jal chadhayein aur shaant rahein.', 'Hanuman Chalisa ka paath karein.', 'Ganesh ji ko durva arpan karein.', 'Peele phool ya chana dal ka daan karein.', 'Shaam ko ghar ke mandir mein ghee ka diya jalayein.', 'Peepal ke neeche sarson ke tel ka diya jalayein.'];

  root.Panchang = { day: day, today: today, RASHI: RASHI, rashifal: function (moonRashi, rashi) { return HOUSE[(moonRashi - rashi + 12) % 12]; }, tip: function (w) { return TIP[w]; } };
  if (typeof module !== 'undefined') { module.exports = root.Panchang; }
})(typeof window !== 'undefined' ? window : {});
