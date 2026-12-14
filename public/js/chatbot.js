document.addEventListener('DOMContentLoaded', () => {
  const fab = document.getElementById('chatbotFab');
  const panel = document.getElementById('chatbotPanel');
  const messages = document.getElementById('chatbotMessages');
  const form = document.getElementById('chatbotForm');
  const input = document.getElementById('chatbotInput');

  let greeted = false;
  let kategoriAktif = null;   // topik (klaster) yang dipilih pengunjung; null = tanya ke semua topik
  let topikCache = null;

  /* Gaya tambahan untuk tombol topik & penanda topik aktif (memakai variabel warna situs). */
  const gaya = document.createElement('style');
  gaya.textContent = `
    .chat-topic-list{display:flex; flex-wrap:wrap; gap:6px; margin-top:8px;}
    .chat-topic-list .chat-suggest{border-radius:999px; font-weight:600; padding:6px 12px;}
    .chat-topic-bar{
      flex:none; display:flex; align-items:center; justify-content:space-between; gap:8px;
      padding:6px 12px; font-size:12.5px; border-top:1px solid var(--line);
      background:var(--surface); color:var(--heading-900);
    }
    .chat-topic-bar[hidden]{display:none;}
    .chat-topic-change{
      font:inherit; font-size:12px; color:inherit; background:transparent; cursor:pointer;
      border:1px solid var(--line); border-radius:999px; padding:3px 10px;
    }
    .chat-topic-change:hover, .chat-topic-change:focus-visible{border-color:var(--gold-500); outline:none;}
  `;
  document.head.appendChild(gaya);

  /* Penanda "Topik: ..." di atas kolom ketik */
  const topikBar = document.createElement('div');
  topikBar.className = 'chat-topic-bar';
  topikBar.hidden = true;
  const topikLabel = document.createElement('span');
  const topikGanti = document.createElement('button');
  topikGanti.type = 'button';
  topikGanti.className = 'chat-topic-change';
  topikGanti.textContent = 'Ganti topik';
  topikBar.appendChild(topikLabel);
  topikBar.appendChild(topikGanti);
  messages.insertAdjacentElement('afterend', topikBar);

  function setTopik(nama){
    kategoriAktif = nama || null;
    topikBar.hidden = !kategoriAktif;
    topikLabel.textContent = '';
    if(kategoriAktif){
      topikLabel.appendChild(document.createTextNode('Topik: '));
      const b = document.createElement('strong');
      b.textContent = kategoriAktif;
      topikLabel.appendChild(b);
    }
  }
  topikGanti.addEventListener('click', () => tampilkanTopik(false));

  async function muatTopik(){
    if(topikCache) return topikCache;
    const res = await bp2tlChatbotKategori();
    if(res && res.success && Array.isArray(res.kategori)) topikCache = res.kategori;
    return topikCache || [];
  }

  /* Tombol pilihan topik (mis. Diklat Pelaut). Boleh diabaikan: pengunjung tetap bisa langsung mengetik. */
  async function tampilkanTopik(awal){
    const daftar = await muatTopik();
    if(!daftar.length) return;

    const el = document.createElement('div');
    el.className = 'chat-bubble bot';
    const lead = document.createElement('div');
    lead.textContent = awal
      ? 'Pilih topik di bawah ini, atau langsung ketik pertanyaan Anda.'
      : 'Silakan pilih topik lain, atau langsung ketik pertanyaan Anda.';
    const wrap = document.createElement('div');
    wrap.className = 'chat-topic-list';

    daftar.forEach((t) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'chat-suggest';
      b.textContent = t.nama;
      b.addEventListener('click', () => pilihTopik(t.nama));
      wrap.appendChild(b);
    });
    if(!awal && kategoriAktif){
      const semua = document.createElement('button');
      semua.type = 'button';
      semua.className = 'chat-suggest';
      semua.textContent = 'Semua topik';
      semua.addEventListener('click', () => {
        setTopik(null);
        addBotBubble('Baik, pertanyaan Anda akan dicari di semua topik.');
      });
      wrap.appendChild(semua);
    }

    el.appendChild(lead);
    el.appendChild(wrap);
    messages.appendChild(el);
    scrollToBottom();
  }

  async function pilihTopik(nama){
    addUserBubble(nama);
    setTopik(nama);
    const typingEl = addTyping();
    const res = await bp2tlChatbotKategori(nama);
    typingEl.remove();

    const contoh = (res && res.success && Array.isArray(res.contoh)) ? res.contoh : [];
    if(contoh.length){
      addSuggestions(contoh, {
        lead: 'Topik ' + nama + ' dipilih. Silakan ketik pertanyaan Anda, atau pilih salah satu contoh berikut.',
        foot: 'Ingin topik lain? Tekan "Ganti topik" di atas kolom ketik.'
      });
    }else{
      addBotBubble('Topik ' + nama + ' dipilih. Silakan ketik pertanyaan Anda.');
    }
    input.focus();
  }

  function openPanel(){
    panel.classList.remove('closing');
    panel.classList.add('open');
    fab.classList.add('open', 'seen');
    fab.setAttribute('aria-expanded', 'true');
    input.focus();
    if(!greeted){
      greeted = true;
      const typingEl = addTyping();
      setTimeout(() => {
        typingEl.remove();
        addBotBubble('Halo, sobat BP2TL! Saya Taro, asisten virtual BP2TL Jakarta. Tanyakan apa saja seputar layanan BP2TL, nanti saya bantu jawab sesuai data yang ada. Kalau belum ada jawabannya, Anda bisa mengajukan pertanyaan lewat tab "Ajukan Pertanyaan".');
        tampilkanTopik(true);
      }, 700);
    }
  }

  function closePanel(){
    panel.classList.remove('open');
    panel.classList.add('closing');
    fab.classList.remove('open');
    fab.setAttribute('aria-expanded', 'false');
    const finish = () => panel.classList.remove('closing');
    panel.addEventListener('animationend', (e) => { if(e.target === panel) finish(); }, { once: true });
    setTimeout(finish, 350); /* jaga-jaga kalau animationend tidak terpanggil */
  }

  fab.addEventListener('click', () => {
    if(panel.classList.contains('open')) closePanel();
    else openPanel();
  });

  async function tanya(text){
    addUserBubble(text);
    const typingEl = addTyping();

    const res = await bp2tlTanyaChatbot(text, kategoriAktif || '');
    typingEl.remove();

    if(!res.success){
      addBotBubble(res.message || 'Maaf, terjadi kendala saat menghubungi server. Coba lagi sebentar lagi.');
      return;
    }

    if(res.ditemukan){
      const bubble = addBotBubble(res.jawaban);
      if(res.pertanyaan_terkait){
        // Ditemukan lewat isi jawaban (mis. nama orang): tampilkan pertanyaan aslinya sebagai konteks.
        const ctx = document.createElement('span');
        ctx.className = 'src';
        ctx.style.margin = '0 0 6px';
        ctx.textContent = 'Terkait: ' + res.pertanyaan_terkait;
        bubble.insertBefore(ctx, bubble.firstChild);
      }
      if(res.dijawab_oleh){
        const by = document.createElement('span');
        by.className = 'src';
        by.textContent = 'Dijawab oleh: ' + res.dijawab_oleh;
        bubble.appendChild(by);
        scrollToBottom();
      }
    }else if(Array.isArray(res.saran) && res.saran.length){
      addSuggestions(res.saran);
    }else{
      addBotBubble('Belum ada jawaban untuk pertanyaan ini di database kami. Anda bisa mengajukannya sebagai pertanyaan resmi lewat tab "Ajukan Pertanyaan" di halaman ini supaya dijawab langsung oleh admin.');
    }
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if(!text) return;
    input.value = '';
    input.focus();
    tanya(text);
  });

  /* Pertanyaan yang mirip/ambigu: tawarkan pilihan yang bisa diklik */
  function addSuggestions(list, opsi = {}){
    const el = document.createElement('div');
    el.className = 'chat-bubble bot';

    const lead = document.createElement('div');
    lead.textContent = opsi.lead || 'Saya belum menemukan jawaban yang pasti. Apakah maksud Anda salah satu dari ini?';

    const wrap = document.createElement('div');
    wrap.className = 'chat-suggest-list';
    list.forEach((q) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'chat-suggest';
      b.textContent = q;
      b.addEventListener('click', () => tanya(q));
      wrap.appendChild(b);
    });

    const foot = document.createElement('span');
    foot.className = 'src';
    foot.textContent = opsi.foot || 'Bukan yang dimaksud? Ajukan sebagai pertanyaan resmi lewat tab "Ajukan Pertanyaan".';

    el.appendChild(lead);
    el.appendChild(wrap);
    el.appendChild(foot);
    messages.appendChild(el);
    scrollToBottom();
  }

  function addUserBubble(text){
    const el = document.createElement('div');
    el.className = 'chat-bubble user';
    el.textContent = text;
    messages.appendChild(el);
    scrollToBottom();
    return el;
  }
  /* ---------------------------------------------------------------
     formatBotText — mengubah teks panjang menjadi HTML rapi.
     Mendukung pola data nyata dari DB:
       • Baris diawali "- " / "• " / "· " / "* "  → <ul><li>
       • Baris diawali "N. "                        → <ol><li>
       • "Label:" sendirian di baris (Visi:, Misi:) → <h4> label
       • "**teks**" / "# teks"                     → heading / bold
       • **kata** di dalam kalimat                 → <strong>
       • "Nama : Nilai" (key-value)                → baris definisi
       • Baris kosong antar blok                   → pemisah paragraf
       • Teks panjang otomatis dibagi per kalimat  → <p> yang nyaman dibaca
     --------------------------------------------------------------- */
  function formatBotText(raw){
    if(!raw || !raw.trim()) return '';

    // Escape HTML — harus dilakukan pertama sebelum apapun
    function esc(s){
      return String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    // Inline: **bold**, `code`
    function inline(s){
      return s
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/`(.+?)`/g, '<code>$1</code>');
    }

    // Normalisasi bullet karakter "·" (middle dot U+00B7) → "-"
    // dan " - " di awal baris dengan spasi aneh
    const normalized = raw
      .replace(/\r\n/g, '\n').replace(/\r/g, '\n')
      .replace(/^[ \t]*·[ \t]*/gm, '- ')          // · → bullet biasa
      .replace(/^[ \t]*•[ \t]*/gm, '- ')           // • → bullet biasa
      .replace(/^[ \t]*–[ \t]*/gm, '- ')           // – (em-dash) → bullet
      .replace(/^[ \t]*\*[ \t]+/gm, '- ')          // * item → bullet
      .replace(/\n{3,}/g, '\n\n');                  // max 2 baris kosong berurutan

    const lines = normalized.split('\n');
    const html  = [];
    let inUl = false, inOl = false, inP = false;

    function closeUl(){ if(inUl){ html.push('</ul>'); inUl = false; } }
    function closeOl(){ if(inOl){ html.push('</ol>'); inOl = false; } }
    function closeP() { if(inP) { html.push('</p>'); inP = false; } }
    function closeLists(){ closeUl(); closeOl(); }
    function closeAll() { closeP(); closeLists(); }

    lines.forEach(function(raw){
      const line = raw.trimEnd();
      const trimmed = line.trim();

      // ── Baris kosong ────────────────────────────────────────────
      if(trimmed === ''){ closeAll(); return; }

      // ── Markdown heading: # Judul ───────────────────────────────
      const hMatch = trimmed.match(/^(#{1,3})\s+(.+)/);
      if(hMatch){
        closeAll();
        const lvl = Math.min(hMatch[1].length + 2, 5);
        html.push('<h' + lvl + ' class="cb-h">' + inline(esc(hMatch[2])) + '</h' + lvl + '>');
        return;
      }

      // ── Label tunggal di akhir baris dengan titik dua ───────────
      // Contoh: "Visi:", "Misi:", "Pejabat:", "Fungsi:"
      // Syarat: TIDAK ada teks tambahan setelah titik dua (atau hanya spasi)
      const labelMatch = trimmed.match(/^([A-Za-zÀ-öø-ÿ\s]{2,40}):$/);
      if(labelMatch){
        closeAll();
        html.push('<p class="cb-label">' + esc(labelMatch[1].trim()) + '</p>');
        return;
      }

      // ── Bold penuh satu baris: **Teks** ─────────────────────────
      const boldFull = trimmed.match(/^\*\*(.+)\*\*$/);
      if(boldFull){
        closeAll();
        html.push('<p class="cb-label">' + esc(boldFull[1]) + '</p>');
        return;
      }

      // ── Ordered list: "1. ", "2. " ──────────────────────────────
      const olMatch = trimmed.match(/^(\d+)\.\s+(.+)/);
      if(olMatch){
        closeP(); closeUl();
        if(!inOl){ html.push('<ol class="cb-list">'); inOl = true; }
        html.push('<li>' + inline(esc(olMatch[2])) + '</li>');
        return;
      }

      // ── Bullet list: "- teks" ────────────────────────────────────
      const ulMatch = trimmed.match(/^-\s+(.+)/);
      if(ulMatch){
        closeP(); closeOl();
        if(!inUl){ html.push('<ul class="cb-list">'); inUl = true; }
        html.push('<li>' + inline(esc(ulMatch[1])) + '</li>');
        return;
      }

      // ── Key : Value — "Nama Jabatan : Nilai" ────────────────────
      // Hanya di luar list, dan hanya bila bagian kiri <= 50 karakter
      const kvMatch = trimmed.match(/^([^:]{2,50})\s*:\s+(.+)/);
      if(kvMatch && !inUl && !inOl){
        closeAll();
        html.push(
          '<p class="cb-kv"><span class="cb-kv-k">' + esc(kvMatch[1].trim()) + ':</span> ' +
          inline(esc(kvMatch[2].trim())) + '</p>'
        );
        return;
      }

      // ── Teks biasa → paragraf ───────────────────────────────────
      closeLists();
      if(!inP){ html.push('<p>'); inP = true; }
      else { html.push(' '); }                    // sambung dalam <p> yang sama
      html.push(inline(esc(trimmed)));
    });

    closeAll();
    return html.join('');
  }

  function addBotBubble(text){
    const el = document.createElement('div');
    el.className = 'chat-bubble bot';
    el.innerHTML = formatBotText(text);
    messages.appendChild(el);
    scrollToBottom();
    return el;
  }
  function addTyping(){
    const el = document.createElement('div');
    el.className = 'chat-typing';
    el.innerHTML = '<span></span><span></span><span></span>';
    messages.appendChild(el);
    scrollToBottom();
    return el;
  }
  function scrollToBottom(){
    messages.scrollTop = messages.scrollHeight;
  }
});