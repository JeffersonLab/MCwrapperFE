// Reaction composer for ReactionFilterLines: chips (mode A), typed text (mode B) or both kept in sync (mode C).
// The original selects / m-M buttons / decay checkboxes stay the source of truth (hidden), so MakeConfigLines
// and the resonance folding produce exactly the same lines as before.
(function(){
    "use strict";
    var MODE=((document.currentScript && document.currentScript.getAttribute("data-mode")) || "C").toUpperCase();
    var CHIPS=MODE !== "B", TEXT=MODE !== "A";
    function $(id) { return document.getElementById(id); }
    function El(tag, cls, text) { var e=document.createElement(tag); if(cls) e.className=cls; if(text !== undefined) e.textContent=text; return e; }

    var PICK=window.RF_PICK || { META:{}, TEMPLATES:[], COMMON:[] };
    var INITIAL=[1, 14, 0];
    var FLAG_TXT=["", "?", "!"];
    // typed names; none contain "(" so a "(" always opens a decay
    var NAME={ 0:"X", 1:"gamma", 2:"e+", 3:"e-", 4:"nu", 5:"mu+", 6:"mu-", 7:"pi0", 8:"pi+", 9:"pi-", 10:"KL", 11:"K+", 12:"K-",
        13:"n", 14:"p", 15:"pbar", 16:"KS", 17:"eta", 18:"Lambda", 19:"Sigma+", 20:"Sigma0", 21:"Sigma-", 22:"Xi0", 23:"Xi-", 24:"Omega-",
        25:"nbar", 26:"Lambdabar", 27:"antiSigma-", 28:"antiSigma0", 29:"antiSigma+", 30:"antiXi0", 31:"antiXi+", 32:"antiOmega+",
        33:"omega", 34:"phi", 35:"etaprime", 42:"rho+", 43:"rho-", 44:"rho0", 163:"a0", 164:"f0", 165:"K*0", 166:"K*+", 167:"K*-",
        168:"K*0bar", 169:"K1+", 170:"K1-", 171:"b1+", 172:"Sigma*-", 173:"Sigma*0", 174:"Sigma*+", 182:"Delta++", 183:"J/psi",
        189:"D0", 190:"D+", 191:"D*0", 192:"D*+", 193:"Lambdac", 194:"D0bar", 195:"D-", 196:"D*-" };
    var CAT_TXT={ lep:"lepton", meson:"meson", baryon:"baryon", anti:"antibaryon", res:"resonance", heavy:"charm" };
    var GREEK={ "\u03B3":"gamma", "\u03C0":"pi", "\u03B7":"eta", "\u03C9":"omega", "\u03C6":"phi", "\u03C1":"rho", "\u039B":"lambda", "\u03BB":"lambda",
        "\u03A3":"sigma", "\u03C3":"sigma", "\u039E":"xi", "\u03BE":"xi", "\u03A9":"omega", "\u0394":"delta", "\u03BC":"mu", "\u03BD":"nu",
        "\u03A8":"psi", "\u03C8":"psi", "\u207A":"+", "\u207B":"-", "\u2070":"0", "\u00B0":"0", "\u2080":"0", "\u2081":"1", "\u2097":"l", "\u209B":"s",
        "\u0305":"bar", "\u0304":"bar", "\u2192":"->", "\u2212":"-" };
    function Normalize(s) { return s.replace(/[\u03B3\u03C0\u03B7\u03C9\u03C6\u03C1\u039B\u03BB\u03A3\u03C3\u039E\u03BE\u03A9\u0394\u03BC\u03BD\u03A8\u03C8\u207A\u207B\u2070\u00B0\u2080\u2081\u2097\u209B\u0305\u0304\u2192\u2212]/g, function(c){ return GREEK[c]; }).replace(/=>/g, "->"); }

    var LABEL={}, ORDER={}, GIDS=[];
    PartArray.forEach(function(p, i){ LABEL[p.geantID]=p.Particle; ORDER[p.geantID]=100 + i; GIDS.push(p.geantID); });
    (PICK.COMMON || []).forEach(function(g, i){ ORDER[g]=i; });
    function Label(g) { return LABEL[g] !== undefined ? LABEL[g] : "?"; }

    // search keys per particle; ALIAS = unambiguous key -> geantID
    var KEYS={}, ALIAS={}, owners={};
    GIDS.forEach(function(g){
        var meta=PICK.META[g] || ["", ""];
        var keys=[String(NAME[g]).toLowerCase()].concat(meta[1].split(/\s+/).filter(Boolean), Normalize(Label(g)).replace(/\s+/g, "").toLowerCase());
        KEYS[g]=keys.filter(function(k, i){ return keys.indexOf(k) === i; });
        KEYS[g].forEach(function(k){ (owners[k]=owners[k] || []).push(g); });
    });
    GIDS.forEach(function(g){ ALIAS[String(NAME[g]).toLowerCase()]=g; });
    Object.keys(owners).forEach(function(k){
        if(ALIAS[k] === undefined && owners[k].length === 1 && k !== "sigma")
            ALIAS[k]=owners[k][0];
    });
    var ALIAS_BY_LEN=Object.keys(ALIAS).sort(function(a, b){ return b.length - a.length; });
    function Lookup(word) { var g=ALIAS[Normalize(word).toLowerCase()]; return g === undefined ? null : g; }
    function TemplatesFor(g) { return (PICK.TEMPLATES || []).filter(function(t){ return t[0] === g && t[1].every(function(d){ return LABEL[d] !== undefined; }); }).map(function(t){ return t[1]; }); }
    function Rank(q, pool)
    {
        q=Normalize(q).toLowerCase();
        var out=[];
        pool.forEach(function(g){
            var best=9;
            (KEYS[g] || []).forEach(function(k, ix){
                var s=k === q ? 0 : k.indexOf(q) === 0 ? (ix === 0 ? 1 : 2) : q.length > 2 && k.indexOf(q) > 0 ? 4 : 9;
                if(s < best)
                    best=s;
            });
            if(best < 9)
                out.push([best, ORDER[g], g]);
        });
        out.sort(function(a, b){ return a[0] - b[0] || a[1] - b[1]; });
        return out.map(function(x){ return x[2]; });
    }

    /* ---- model: { init:[g, g], products:[{ g, flag:0|1|2 (none/m/M), decay:null|[...] }] } ---- */
    function Clone(m) { return JSON.parse(JSON.stringify(m)); }
    function NodeAt(m, path) { var list=m.products, n=null; path.forEach(function(ix){ n=list[ix]; list=n.decay || []; }); return n; }
    function ListAt(m, ppath) { return ppath.length ? NodeAt(m, ppath).decay : m.products; }
    function Item(it) { return NAME[it.g] + FLAG_TXT[it.flag] + (it.decay ? "(" + it.decay.map(Item).join(" ") + ")" : ""); }
    function Serialize(m) { return m.init.map(function(g){ return NAME[g]; }).join(" ") + " -> " + m.products.map(Item).join(" "); }
    function PrettyItem(it) { return Label(it.g) + (it.decay ? "(" + it.decay.map(PrettyItem).join(" ") + ")" : ""); }
    function Pretty(m) { return m.init.map(Label).join(" ") + " \u2192 " + m.products.map(PrettyItem).join(" "); }

    function Parse(text)
    {
        var s=Normalize(text).toLowerCase(), i=0, n=s.length;
        function Fail(msg) { throw { rbMsg:msg }; }
        function Ws() { while(i < n && /[\s,]/.test(s[i])) i++; }
        function IsArrow() { return s.startsWith("->", i) || s[i] === ">"; }
        function Particle()
        {
            for(var a=0; a < ALIAS_BY_LEN.length; a++)
            {
                var k=ALIAS_BY_LEN[a], e=i + k.length;
                if(s.startsWith(k, i) && (e >= n || /[\s,()?!>]/.test(s[e]) || s.startsWith("->", e)))
                {
                    i=e;
                    return ALIAS[k];
                }
            }
            var m=/^[^\s,()?!]+/.exec(s.slice(i));
            Fail('Unknown particle "' + (m ? m[0] : s[i]) + '"');
        }
        function Items(closed)
        {
            var out=[];
            for(;;)
            {
                Ws();
                if(i >= n)
                {
                    if(closed)
                        Fail('Missing ")" to close a decay');
                    return out;
                }
                if(s[i] === ")")
                {
                    if(!closed)
                        Fail('Unexpected ")"');
                    i++;
                    return out;
                }
                if(IsArrow())
                    Fail('Only one "->" is needed; put decays in ( )');
                out.push(One());
            }
        }
        function One()
        {
            var it={ g:Particle(), flag:0, decay:null };
            for(;;)
            {
                if(s[i] === "?") { it.flag=1; i++; continue; }
                if(s[i] === "!") { it.flag=2; i++; continue; }
                var save=i;
                Ws();
                if(s[i] === "(" && !it.decay)
                {
                    i++;
                    Ws();
                    if(s.startsWith("->", i))
                        i+=2;
                    it.decay=Items(true);
                    continue;
                }
                i=save;
                return it;
            }
        }
        var init=[];
        Ws();
        while(i < n && !IsArrow())
        {
            var g=Particle();
            if(INITIAL.indexOf(g) < 0)
                Fail(Label(g) + " can't be an initial particle: use gamma, p or X");
            init.push(g);
            Ws();
        }
        if(!init.length)
            Fail("Start with the two initial particles, e.g. gamma p");
        if(i >= n)
            Fail('Add "->" and then the products');
        if(init.length !== 2)
            Fail("Give exactly two initial particles, e.g. gamma p");
        i+=s[i] === ">" ? 1 : 2;
        return { init:init, products:Items(false) };
    }

    /* ---- the original builder <-> model ---- */
    function ReadLine(div, level)
    {
        var out=[], kids=div.children, passed=false;
        for(var i=0; i < kids.length; i++)
        {
            var k=kids[i];
            if(k.tagName === "FONT") { passed=true; continue; }
            if(!passed || k.tagName !== "SELECT")
                continue;
            var tri=kids[i + 1], chk=kids[i + 2], v=tri ? tri.value : "";
            var it={ g:parseInt(k.value, 10), flag:v === "m" ? 1 : v === "M" ? 2 : 0, decay:null };
            if(chk && chk.type === "checkbox" && chk.checked)
            {
                var line=$("DecayLine" + chk.id.split("_")[0] + "_" + (level + 1));
                it.decay=line && line.children.length ? ReadLine(line, level + 1) : [];
            }
            out.push(it);
        }
        return out;
    }
    function Read() { return { init:[parseInt($("iPart1_0").value, 10), parseInt($("iPart2_0").value, 10)], products:ReadLine($("DecayLineDecayfPart0_0"), 0) }; }
    function BuildLine(addBtn, line, level, items)
    {
        items.forEach(function(it){
            AddSelector(level, addBtn);
            var sels=line.getElementsByTagName("select"), sel=sels[sels.length - 1];
            sel.value=String(it.g);
            var tri=sel.nextElementSibling, chk=tri.nextElementSibling;
            tri.setAttribute("state", it.flag);
            tri.value=["", "m", "M"][it.flag];
            if(it.decay)
            {
                chk.checked=true;
                addDecayLine(chk.id);
                var dl=$("DecayLine" + chk.id.split("_")[0] + "_" + (level + 1));
                BuildLine($("add" + dl.id), dl, level + 1, it.decay);
            }
        });
    }
    function Apply(m)
    {
        $("iPart1_0").value=String(m.init[0]);
        $("iPart2_0").value=String(m.init[1]);
        var line0=$("DecayLineDecayfPart0_0"), font=line0.getElementsByTagName("font")[0];
        while(font.nextSibling)
            line0.removeChild(font.nextSibling);
        [].slice.call($("DecayLevels").children).forEach(function(c){
            if(c.tagName === "DIV" && c.id !== "DecayLevel_0")
                c.parentNode.removeChild(c);
        });
        BuildLine($("addDecayLineDecayfPart0_0"), line0, 0, m.products);
    }

    var model=null, applying=false;
    function Commit(m, focusKey)
    {
        model=m;
        applying=true;
        try { Apply(model); MakeConfigLines(); }
        finally { applying=false; }
        RenderAll(focusKey);
    }
    function Sync()
    {
        if(applying)
            return;
        var m=Read();
        if(!model || Serialize(m) !== Serialize(model))
        {
            model=m;
            RenderAll();
        }
    }
    var live;
    function Say(msg) { live.textContent=""; setTimeout(function(){ live.textContent=msg; }, 30); }

    /* ---- UI ---- */
    var CSS=[
        ".rb-panel .panel-head { display: flex; align-items: center; gap: 10px; }",
        ".rb-view { display: inline-flex; margin-left: auto; padding: 2px; border: 1px solid var(--input-border); border-radius: 999px; }",
        ".rb-view button { padding: 4px 14px; border: none; border-radius: 999px; background: transparent; color: var(--muted); font: 13px var(--font); cursor: pointer; }",
        ".rb-view button:hover { color: var(--strong); }",
        ".rb-view button[aria-pressed=true] { background: var(--accent-soft); color: var(--strong); }",
        ".rb-view button:focus-visible { outline: 2px solid var(--accent); outline-offset: 1px; }",
        ".rb-type[hidden], .rb-tree[hidden] { display: none; }",
        ".rb-hidden { display: none !important; }",
        ".rb-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }",
        ".rb-type { position: relative; margin-bottom: 12px; }",
        ".rb-type label { display: block; margin-bottom: 5px; color: var(--muted); font-size: 12.5px; font-weight: 500; letter-spacing: 0.4px; }",
        ".rb-input { display: flex; align-items: center; gap: 8px; padding: 0 10px; border: 1px solid var(--input-border); border-radius: 8px; background: var(--input-bg); transition: border-color 0.15s, box-shadow 0.15s; }",
        ".rb-input:focus-within { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); }",
        ".rb-input.bad { border-color: var(--danger); box-shadow: 0 0 0 3px rgba(255, 90, 60, 0.15); }",
        ".rb-input .rb-prompt { color: var(--accent); font: 600 15px ui-monospace, SFMono-Regular, Menlo, monospace; }",
        "#rbText { flex: 1; min-width: 0; padding: 10px 0; border: none; outline: none; background: transparent; color: var(--strong); font: 15px ui-monospace, SFMono-Regular, Menlo, monospace; }",
        ".rb-hint { margin-top: 5px; color: var(--muted); font-size: 12px; }",
        ".rb-hint kbd { padding: 0 4px; border: 1px solid var(--input-border); border-radius: 3px; font: 11px ui-monospace, monospace; }",
        ".rb-err { min-height: 1.2em; margin-top: 3px; color: var(--muted); font-size: 12.5px; }",
        ".rb-err.bad { color: var(--danger); }",
        ".rb-suggest { position: absolute; z-index: 60; left: 0; right: 0; top: calc(100% - 34px); max-height: 280px; margin: 0; padding: 4px; overflow-y: auto; list-style: none; border: 1px solid var(--accent); border-radius: 8px; background: var(--bg); box-shadow: 0 10px 28px rgba(0, 0, 0, 0.45); }",
        ".rb-suggest li { display: flex; align-items: baseline; gap: 10px; padding: 6px 10px; border-radius: 5px; cursor: pointer; }",
        ".rb-suggest li[aria-selected=true], .rb-suggest li:hover { background: var(--accent-soft); }",
        ".rb-suggest .l { min-width: 70px; color: var(--strong); font-size: 15px; }",
        ".rb-suggest .n { color: var(--accent); font: 13px ui-monospace, monospace; }",
        ".rb-suggest .c { margin-left: auto; color: var(--muted); font-size: 11.5px; }",
        ".rb-tree { display: flex; flex-direction: column; gap: 2px; }",
        ".rb-row { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 5px 6px; border-radius: 8px; transition: background 0.15s; }",
        ".rb-row.hl { background: var(--accent-faint); }",
        ".rb-sub { margin-left: calc(var(--depth) * 22px); padding-left: 12px; border-left: 2px solid var(--border); border-radius: 0 8px 8px 0; }",
        ".rb-arrow { margin: 0 2px; color: var(--accent); font-size: 18px; }",
        ".rb-parent { color: var(--muted); font-size: 14px; }",
        ".rb-chip { position: relative; display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 4px 12px; border: 1px solid var(--input-border); border-radius: 999px; background: var(--input-bg); color: var(--strong); font: 16px var(--font); cursor: pointer; transition: border-color 0.15s, background 0.15s, transform 0.1s; }",
        ".rb-chip:hover, .rb-chip:focus-visible { border-color: var(--accent); background: var(--accent-soft); outline: none; box-shadow: 0 0 0 3px var(--accent-soft); }",
        ".rb-chip:active { transform: scale(0.97); }",
        ".rb-chip.init { color: var(--text); background: transparent; }",
        ".rb-chip.m { border: 2px dashed #d9534f; }",
        ".rb-chip.M { border: 2px solid #8e44ad; }",
        ".rb-tag { padding: 1px 6px; border-radius: 999px; font-size: 10.5px; font-weight: 600; letter-spacing: 0.4px; text-transform: uppercase; }",
        ".rb-tag.m { background: rgba(217, 83, 79, 0.18); color: #e0716d; }",
        ".rb-tag.M { background: rgba(142, 68, 173, 0.22); color: #b77fd6; }",
        ".rb-num { display: inline-grid; place-items: center; min-width: 18px; height: 18px; padding: 0 4px; border-radius: 9px; background: var(--accent); color: var(--bg); font-size: 11px; font-weight: 700; }",
        ".rb-add { border-style: dashed; color: var(--accent); background: transparent; font-size: 14px; }",
        ".rb-examples { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 12px; color: var(--muted); font-size: 12.5px; }",
        ".rb-examples button { padding: 3px 9px; border: 1px solid var(--border); border-radius: 999px; background: transparent; color: var(--text); font: 13px var(--font); cursor: pointer; }",
        ".rb-examples button:hover, .rb-examples button:focus-visible { border-color: var(--accent); color: var(--strong); outline: none; }",
        ".rb-pick-flags { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 10px -10px -10px; padding: 8px 10px; border-top: 1px solid var(--border); border-radius: 0 0 8px 8px; background: var(--accent-faint); }",
        ".rb-pick-flags[hidden] { display: none; }",
        ".rb-pick-flags .lab { margin-right: 4px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase; }",
        ".rb-pick-flags button { padding: 5px 11px; border: 1px solid var(--input-border); border-radius: 999px; background: transparent; color: var(--text); font: 13px var(--font); cursor: pointer; }",
        ".rb-pick-flags button:hover, .rb-pick-flags button:focus-visible { border-color: var(--accent); color: var(--strong); outline: none; }",
        ".rb-pick-flags button[aria-pressed=true][data-flag='1'] { border: 2px dashed #d9534f; background: rgba(217, 83, 79, 0.14); color: var(--strong); }",
        ".rb-pick-flags button[aria-pressed=true][data-flag='2'] { border: 2px solid #8e44ad; background: rgba(142, 68, 173, 0.16); color: var(--strong); }",
        ".rb-pick-flags .rm { margin-left: auto; border-color: transparent; color: var(--danger); }",
        ".rb-pick-flags .rm:hover, .rb-pick-flags .rm:focus-visible { border-color: var(--danger); color: var(--danger); }",
        ".rb-empty { color: var(--muted); font-size: 13px; padding: 4px; }",
        "@media (prefers-reduced-motion: reduce) { .rb-panel * { transition: none !important; } }"
    ].join("\n");

    var panel, tree, text, inputWrap, sugg, errEl, typeBox;
    var EXAMPLES=["gamma p -> p pi+ pi-", "gamma p -> p omega(pi+ pi- pi0)", "gamma p -> K+ Lambda(p pi-)", "gamma p -> p eta(gamma gamma)", "gamma p -> p phi(K+ K-)", "gamma p -> pi+ n?"];

    function BuildPanel()
    {
        var style=El("style");
        style.textContent=CSS;
        document.head.appendChild(style);
        var legacy=$("DecayLevels").closest("section");
        legacy.classList.add("rb-hidden");
        panel=El("section", "sub-panel rb-panel");
        var head=El("div", "panel-head");
        head.appendChild(El("h2", "panel-title", "Reaction"));
        if(TEXT && CHIPS)
        {
            var view=El("div", "rb-view");
            view.setAttribute("role", "group");
            view.setAttribute("aria-label", "Editor style");
            [["chips", "Chips"], ["text", "Text"]].forEach(function(v){
                var b=El("button", "", v[1]);
                b.type="button";
                b.dataset.view=v[0];
                b.addEventListener("click", function(){ SetView(v[0], true); });
                view.appendChild(b);
            });
            head.appendChild(view);
        }
        panel.appendChild(head);
        if(TEXT)
        {
            typeBox=BuildText();
            panel.appendChild(typeBox);
        }
        if(CHIPS)
        {
            tree=El("div", "rb-tree");
            tree.setAttribute("role", "group");
            tree.setAttribute("aria-label", "Reaction particles");
            BindTree();
            BindMenu();
            panel.appendChild(tree);
        }
        var ex=El("div", "rb-examples");
        ex.appendChild(El("span", "", "Examples:"));
        EXAMPLES.forEach(function(t){
            var m=Parse(t), b=El("button", "", Pretty(m));
            b.type="button";
            b.title=t;
            b.addEventListener("click", function(){ Commit(Parse(t)); if(TEXT) SetText(); Say("Loaded " + Pretty(model)); });
            ex.appendChild(b);
        });
        panel.appendChild(ex);
        live=El("div", "rb-sr");
        live.setAttribute("aria-live", "polite");
        panel.appendChild(live);
        var flags=$("GlobalFlags").closest("section");
        flags.parentNode.insertBefore(panel, flags);
        UpdateHelp();
        if(TEXT && CHIPS)
        {
            var saved=null;
            try { saved=localStorage.getItem("rbView"); } catch(e) {}
            SetView(saved === "text" ? "text" : "chips", false);
        }
    }
    function SetView(v, focus)
    {
        try { localStorage.setItem("rbView", v); } catch(e) {}
        ClosePop();
        CloseMenu();
        typeBox.hidden=v !== "text";
        tree.hidden=v !== "chips";
        [].forEach.call(panel.querySelectorAll(".rb-view button"), function(b){ b.setAttribute("aria-pressed", String(b.dataset.view === v)); });
        if(v === "text" && model)
            SetText();
        if(focus)
        {
            if(v === "text")
                text.focus();
            else
            {
                var c=tree.querySelector("[data-key]");
                if(c)
                    c.focus();
            }
        }
    }
    function UpdateHelp()
    {
        var ol=document.querySelector(".rf-help ol");
        if(!ol)
            return;
        var typed='<li><b>Type</b> the reaction, e.g. <code>gamma p -&gt; p omega(pi+ pi- pi0)</code>. Suggestions appear as you type; <kbd>Tab</kbd> or <kbd>Enter</kbd> accepts one. '
            + 'Put a particle\'s decay in <code>( )</code> (right after typing <code>(</code> you are offered its common decays), add <code>?</code> for <b style="color:#d9534f">missing</b> or <code>!</code> for <b style="color:#8e44ad">not mass constrained</b>.</li>';
        var chips='<li><b>Build</b> with chips: click (or <kbd>Enter</kbd> on) any particle to change it or pick one of its decays; the flags along the bottom of the picker mark it <b style="color:#d9534f">missing</b> or <b style="color:#8e44ad">not mass constrained</b>. '
            + 'Double-click a particle to jump straight to its decays. Right-click (or long-press) for a quick menu: missing, not mass constrained, decays or remove. '
            + '<b>+ add</b> keeps the picker open, so you can keep typing names and pressing <kbd>Enter</kbd>. <kbd>Delete</kbd> removes the focused particle.</li>';
        var both=TEXT && CHIPS ? '<li>Switch between <b>Chips</b> and <b>Text</b> at the top of the Reaction panel; both edit the same reaction.</li>' : "";
        ol.innerHTML=(TEXT ? typed : "") + (CHIPS ? chips : "") + both
            + '<li><b>Include in list of reactions</b> adds the generated line to the list; <b>Save list of reactions and exit</b> sends the list back to the submit form.</li>';
    }

    /* ---- typed input ---- */
    function BuildText()
    {
        var box=El("div", "rb-type");
        var lab=El("label", "", "Type the reaction");
        lab.htmlFor="rbText";
        box.appendChild(lab);
        inputWrap=El("div", "rb-input");
        inputWrap.appendChild(El("span", "rb-prompt", "\u276F"));
        text=El("input");
        text.id="rbText";
        text.type="text";
        text.autocomplete="off";
        text.spellcheck=false;
        text.placeholder="gamma p -> p omega(pi+ pi- pi0)";
        text.setAttribute("role", "combobox");
        text.setAttribute("aria-autocomplete", "list");
        text.setAttribute("aria-expanded", "false");
        text.setAttribute("aria-controls", "rbSuggest");
        text.setAttribute("aria-describedby", "rbHint rbErr");
        inputWrap.appendChild(text);
        box.appendChild(inputWrap);
        sugg=El("ul", "rb-suggest");
        sugg.id="rbSuggest";
        sugg.setAttribute("role", "listbox");
        sugg.hidden=true;
        box.appendChild(sugg);
        var hint=El("div", "rb-hint");
        hint.id="rbHint";
        hint.innerHTML="<code>( )</code> decay &middot; <code>?</code> missing &middot; <code>!</code> not mass constrained &middot; <kbd>Tab</kbd> completes &middot; Greek letters and &rarr; work too";
        box.appendChild(hint);
        errEl=El("div", "rb-err");
        errEl.id="rbErr";
        errEl.setAttribute("role", "status");
        box.appendChild(errEl);

        var timer=null;
        text.addEventListener("input", function(){
            Suggest();
            clearTimeout(timer);
            timer=setTimeout(function(){ TryText(false); }, 250);
        });
        text.addEventListener("keydown", function(e){
            var open=!sugg.hidden && sugg.items.length;
            if(open && (e.key === "ArrowDown" || e.key === "ArrowUp"))
            {
                e.preventDefault();
                Activate((sugg.active + (e.key === "ArrowDown" ? 1 : -1) + sugg.items.length) % sugg.items.length);
            }
            else if(open && (e.key === "Tab" || e.key === "Enter"))
            {
                e.preventDefault();
                Accept(sugg.active);
            }
            else if(e.key === "Escape" && !sugg.hidden)
            {
                e.preventDefault();
                HideSuggest();
            }
            else if(e.key === "Enter")
            {
                e.preventDefault();
                clearTimeout(timer);
                if(TryText(true))
                {
                    SetText();
                    Say("Reaction set: " + Pretty(model));
                }
            }
        });
        text.addEventListener("click", Suggest);
        text.addEventListener("blur", function(){
            HideSuggest();
            clearTimeout(timer);
            if(TryText(true))
                SetText();
        });
        sugg.addEventListener("mousedown", function(e){
            e.preventDefault();
            var li=e.target.closest("li");
            if(li)
                Accept(parseInt(li.dataset.ix, 10));
        });
        return box;
    }
    function SetText() { text.value=Serialize(model); ShowErr("", false); }
    function ShowErr(msg, final)
    {
        errEl.textContent=msg;
        errEl.classList.toggle("bad", !!msg && final);
        inputWrap.classList.toggle("bad", !!msg && final);
        text.setAttribute("aria-invalid", String(!!msg && final));
    }
    function TryText(final)
    {
        var m;
        try { m=Parse(text.value); }
        catch(e)
        {
            if(!e || !e.rbMsg)
                throw e;
            ShowErr(e.rbMsg, final);
            return false;
        }
        ShowErr("", final);
        if(Serialize(m) !== Serialize(model))
            Commit(m);
        return true;
    }
    function Suggest()
    {
        var v=text.value, c=text.selectionStart, items=[];
        if(c !== text.selectionEnd)
            return HideSuggest();
        var st=c;
        while(st > 0 && !/[\s,()]/.test(v[st - 1]))
            st--;
        var word=v.slice(st, c);
        if(word === "" && v[st - 1] === "(")
        {
            var e=st - 1, k=e;
            while(k > 0 && /\s/.test(v[k - 1])) k--;
            e=k;
            while(k > 0 && !/[\s,()]/.test(v[k - 1])) k--;
            var parent=Lookup(v.slice(k, e).replace(/[?!]+$/, ""));
            if(parent !== null)
                TemplatesFor(parent).forEach(function(t){
                    items.push({ l:"\u2192 " + t.map(Label).join(" "), n:t.map(function(g){ return NAME[g]; }).join(" "), c:"decay", ins:t.map(function(g){ return NAME[g]; }).join(" ") + ") " });
                });
        }
        else if(word && !/[?!]$/.test(word) && !/^[-=]?>?$/.test(word) && word.indexOf(">") < 0)
        {
            var hasArrow=/->|>/.test(Normalize(v.slice(0, st)));
            Rank(word, hasArrow ? GIDS : INITIAL).slice(0, 8).forEach(function(g){
                var cat=(PICK.META[g] || [])[0];
                items.push({ l:Label(g), n:NAME[g], c:CAT_TXT[cat] || "", ins:NAME[g] + " " });
            });
            if(items.length === 1 && items[0].n.toLowerCase() === Normalize(word).toLowerCase())
                items=[];
        }
        sugg.items=items;
        sugg.start=st;
        sugg.end=c;
        sugg.innerHTML="";
        if(!items.length)
            return HideSuggest();
        items.forEach(function(it, ix){
            var li=El("li");
            li.id="rbOpt" + ix;
            li.dataset.ix=ix;
            li.setAttribute("role", "option");
            li.appendChild(El("span", "l", it.l));
            li.appendChild(El("span", "n", it.n));
            li.appendChild(El("span", "c", it.c));
            sugg.appendChild(li);
        });
        sugg.hidden=false;
        text.setAttribute("aria-expanded", "true");
        Activate(0);
    }
    function Activate(ix)
    {
        sugg.active=ix;
        [].forEach.call(sugg.children, function(li, j){ li.setAttribute("aria-selected", String(j === ix)); if(j === ix) li.scrollIntoView({ block:"nearest" }); });
        text.setAttribute("aria-activedescendant", "rbOpt" + ix);
    }
    function HideSuggest()
    {
        sugg.hidden=true;
        sugg.items=sugg.items || [];
        text.setAttribute("aria-expanded", "false");
        text.removeAttribute("aria-activedescendant");
    }
    function Accept(ix)
    {
        var it=sugg.items[ix], v=text.value, after=v.slice(sugg.end);
        if(!it)
            return;
        var ins=/^\s/.test(after) ? it.ins.replace(/\s+$/, "") : it.ins;
        text.value=v.slice(0, sugg.start) + ins + after;
        var caret=sugg.start + ins.length;
        text.setSelectionRange(caret, caret);
        HideSuggest();
        TryText(false);
        Suggest();
    }

    /* ---- chips ---- */
    function Chip(it, key, isInit, num)
    {
        var b=El("button", "rb-chip" + (isInit ? " init" : "") + (it.flag === 1 ? " m" : it.flag === 2 ? " M" : ""));
        b.type="button";
        b.dataset.key="chip:" + key;
        b.appendChild(El("span", "", Label(it.g)));
        var desc=[Label(it.g)];
        if(it.flag === 1) { b.appendChild(El("span", "rb-tag m", "missing")); desc.push("missing"); }
        if(it.flag === 2) { b.appendChild(El("span", "rb-tag M", "no mass fit")); desc.push("not mass constrained"); }
        if(num) { b.appendChild(El("span", "rb-num", String(num))); desc.push("decays, see decay " + num); }
        b.setAttribute("aria-label", desc.join(", ") + (isInit ? ", initial particle" : "") + ". Edit");
        return b;
    }
    function AddBtn(ppath, parentLabel)
    {
        var b=El("button", "rb-chip rb-add", "+ add");
        b.type="button";
        b.dataset.key="add:" + ppath;
        b.setAttribute("aria-label", parentLabel ? "Add a particle to the " + parentLabel + " decay" : "Add a product");
        return b;
    }
    function RenderChips()
    {
        tree.innerHTML="";
        var nums={}, count=0;
        (function Count(list, prefix){
            list.forEach(function(it, ix){
                var p=prefix + ix;
                if(it.decay) { nums[p]=++count; Count(it.decay, p + "."); }
            });
        })(model.products, "");
        var main=El("div", "rb-row rb-main");
        model.init.forEach(function(g, ix){ main.appendChild(Chip({ g:g, flag:0 }, "i" + ix, true)); });
        main.appendChild(El("span", "rb-arrow", "\u2192"));
        model.products.forEach(function(it, ix){ main.appendChild(Chip(it, String(ix), false, nums[ix])); });
        main.appendChild(AddBtn("", ""));
        tree.appendChild(main);
        (function Sub(list, prefix, depth){
            list.forEach(function(it, ix){
                var p=prefix + ix;
                if(!it.decay)
                    return;
                var row=El("div", "rb-row rb-sub");
                row.style.setProperty("--depth", depth - 1);
                row.dataset.of=p;
                row.setAttribute("role", "group");
                row.setAttribute("aria-label", "Decay " + nums[p] + " of " + Label(it.g));
                row.appendChild(El("span", "rb-num", String(nums[p])));
                row.appendChild(El("span", "rb-parent", Label(it.g)));
                row.appendChild(El("span", "rb-arrow", "\u2192"));
                it.decay.forEach(function(k, j){ row.appendChild(Chip(k, p + "." + j, false, nums[p + "." + j])); });
                if(!it.decay.length)
                    row.appendChild(El("span", "rb-empty", "empty decay"));
                row.appendChild(AddBtn(p, Label(it.g)));
                tree.appendChild(row);
                Sub(it.decay, p + ".", depth + 1);
            });
        })(model.products, "", 1);
    }
    function KeyPath(key) { var s=key.split(":")[1]; return s === "" ? [] : s.split(".").map(Number); }
    function BindTree()
    {
        tree.addEventListener("click", function(e){
            var b=e.target.closest("[data-key]");
            if(!b)
                return;
            var key=b.dataset.key;
            if(/^chip:i/.test(key))
                OpenPop({ key:key, mode:"init", ix:parseInt(key.slice(6), 10) });
            else if(/^chip:/.test(key))
                OpenPop({ key:key, mode:"edit", path:KeyPath(key) });
            else
                OpenPop({ key:key, mode:"add", ppath:KeyPath(key) });
        });
        tree.addEventListener("keydown", function(e){
            var b=e.target.closest("[data-key^='chip:']");
            if(!b || /^chip:i/.test(b.dataset.key) || (e.key !== "Delete" && e.key !== "Backspace"))
                return;
            e.preventDefault();
            Remove(KeyPath(b.dataset.key));
        });
        tree.addEventListener("mouseover", function(e){
            var b=e.target.closest("[data-key^='chip:']");
            [].forEach.call(tree.querySelectorAll(".rb-row.hl"), function(r){ r.classList.remove("hl"); });
            if(b)
            {
                var row=tree.querySelector('[data-of="' + b.dataset.key.slice(5) + '"]');
                if(row)
                    row.classList.add("hl");
            }
        });
    }
    function Remove(path)
    {
        var m=Clone(model), list=ListAt(m, path.slice(0, -1)), ix=path[path.length - 1], gone=list[ix];
        list.splice(ix, 1);
        var ppath=path.slice(0, -1).join(".");
        var next=list.length ? "chip:" + (ppath ? ppath + "." : "") + Math.min(ix, list.length - 1) : "add:" + ppath;
        ClosePop();
        Commit(m, next);
        Say("Removed " + Label(gone.g));
    }

    /* ---- particle picker: same layout as the _dev.html picker, with the m/M flags along the bottom ---- */
    var TABS=[["common", "Common"], ["lep", "\u03B3 & leptons"], ["meson", "Mesons"], ["baryon", "Baryons"], ["anti", "Antibaryons"],
              ["res", "Resonances"], ["heavy", "Charm & J/\u03C8"], ["decays", "Decays"]];
    var pop, popSearch, popTabs, popBody, popFlags, ps=null, activeTab="common", addFlag=0;
    function BuildPop()
    {
        pop=El("div", "rf-picker rb-picker");
        pop.hidden=true;
        pop.setAttribute("role", "dialog");
        popSearch=El("input", "rf-pick-search");
        popSearch.type="search";
        popSearch.setAttribute("aria-label", "Search particles");
        popTabs=El("div", "rf-pick-tabs");
        popTabs.setAttribute("role", "tablist");
        TABS.forEach(function(t){
            var b=El("button", "rf-pick-tab", t[1]);
            b.type="button";
            b.dataset.tab=t[0];
            b.setAttribute("role", "tab");
            b.addEventListener("click", function(){ activeTab=t[0]; popSearch.value=""; FillBody(); popSearch.focus(); });
            popTabs.appendChild(b);
        });
        popBody=El("div", "rf-pick-body");
        popFlags=El("div", "rb-pick-flags");
        [popSearch, popTabs, popBody, popFlags].forEach(function(e){ pop.appendChild(e); });
        document.body.appendChild(pop);

        popSearch.addEventListener("input", FillBody);
        popSearch.addEventListener("keydown", function(e){
            var first=popBody.querySelector(".rf-pick-item");
            if(e.key === "Enter" && first) { e.preventDefault(); first.click(); }
            else if(e.key === "ArrowDown" && first) { e.preventDefault(); first.focus(); }
        });
        popBody.addEventListener("keydown", function(e){
            var bs=[].slice.call(popBody.querySelectorAll(".rf-pick-item")), i=bs.indexOf(document.activeElement);
            if(i < 0 || ["ArrowRight", "ArrowDown", "ArrowLeft", "ArrowUp"].indexOf(e.key) < 0)
                return;
            e.preventDefault();
            var j=i + (e.key === "ArrowRight" || e.key === "ArrowDown" ? 1 : -1);
            if(j < 0 && !popSearch.hidden)
                popSearch.focus();
            else if(bs[j])
                bs[j].focus();
        });
        pop.addEventListener("keydown", function(e){
            if(e.key === "Escape")
            {
                e.preventDefault();
                var k=ps && ps.key;
                ClosePop();
                Focus(k);
            }
        });
        document.addEventListener("mousedown", function(e){
            if(!pop.hidden && !pop.contains(e.target) && !e.target.closest("[data-key]"))
                ClosePop();
        });
        window.addEventListener("resize", PlacePop);
        window.addEventListener("scroll", PlacePop, true);
    }
    function Focus(key) { var el=key && tree.querySelector('[data-key="' + key + '"]'); if(el) el.focus(); }
    function OpenPop(state)
    {
        CloseMenu();
        if(!pop)
            BuildPop();
        if(!pop.hidden && ps && ps.key === state.key && ps.mode === state.mode)
            return ClosePop();
        ps=state;
        addFlag=0;
        activeTab="common";
        var bare=ps.mode === "init" || ps.mode === "chooser";
        popSearch.hidden=bare;
        popTabs.hidden=bare;
        popSearch.value="";
        popSearch.placeholder=ps.mode !== "add" ? "Search: pi+, omega, lambda, K*, jpsi\u2026"
            : ps.ppath.length ? "Add to the " + Label(NodeAt(model, ps.ppath).g) + " decay: pi+, omega\u2026" : "Add a product: pi+, omega, lambda, K*, jpsi\u2026";
        pop.setAttribute("aria-label", ps.mode === "add" ? "Add a particle" : ps.mode === "init" ? "Initial particle" : ps.mode === "chooser" ? "Choose a decay" : "Change particle");
        FillBody();
        FillFlags();
        pop.hidden=false;
        PlacePop();
        if(bare)
        {
            var first=popBody.querySelector(".rf-pick-item");
            if(first)
                first.focus();
        }
        else
            popSearch.focus();
    }
    function ClosePop() { if(pop) pop.hidden=true; ps=null; }
    function PlacePop()
    {
        if(!pop || pop.hidden || !ps)
            return;
        var a=tree.querySelector('[data-key="' + ps.key + '"]');
        if(!a)
            return ClosePop();
        var r=a.getBoundingClientRect(), w=pop.offsetWidth, h=pop.offsetHeight;
        pop.style.left=Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + "px";
        pop.style.top=(r.bottom + 4 + h > window.innerHeight - 8 ? Math.max(8, r.top - h - 4) : r.bottom + 4) + "px";
    }
    function CurG() { return ps.mode === "init" ? model.init[ps.ix] : ps.mode === "add" ? null : NodeAt(model, ps.path).g; }
    function Recent() { try { return JSON.parse(localStorage.getItem("rfRecent") || "[]"); } catch(e) { return []; } }
    function Remember(g)
    {
        var r=Recent().filter(function(x){ return x !== g; });
        r.unshift(g);
        try { localStorage.setItem("rfRecent", JSON.stringify(r.slice(0, 8))); } catch(e) {}
    }
    function Section(title) { popBody.appendChild(El("div", "rf-pick-sec", title)); }
    function Grid(cls) { var g=El("div", "rf-pick-grid" + (cls ? " " + cls : "")); popBody.appendChild(g); return g; }
    function PickItem(grid, g, cur)
    {
        var p=(window.RF_PDG || {})[g] || {};
        var b=El("button", "rf-pick-item" + (p.q > 0 ? " q-pos" : p.q < 0 ? " q-neg" : "") + (p.res ? " is-res" : "") + (g === cur ? " current" : ""));
        b.type="button";
        var top=El("span", "top");
        top.appendChild(El("span", "n", Label(g)));
        var jpc=window.RF_JPC_TEXT ? window.RF_JPC_TEXT(g) : "";
        if(jpc)
        {
            var j=El("span", "jpc", jpc);
            j.title="J^PC";
            top.appendChild(j);
        }
        b.appendChild(top);
        b.appendChild(El("span", "s", p.m === undefined ? "unspecified" : (p.m * 1000 < 10 ? (p.m * 1000).toFixed(2) : Math.round(p.m * 1000)) + " MeV" + (p.q ? " \u00B7 " + (p.q > 0 ? "+" : "") + p.q : "")));
        b.title=NAME[g];
        b.addEventListener("click", function(){ Pick(g); });
        grid.appendChild(b);
    }
    function TplItem(grid, t)
    {
        var b=El("button", "rf-pick-item tpl");
        b.type="button";
        b.appendChild(El("span", "n", Label(t[0]) + " \u2192 " + t[1].map(Label).join(" ")));
        b.appendChild(El("span", "s", ps.mode === "chooser" ? "fills its decay" : ps.mode === "add" ? "adds " + Label(t[0]) + " with its decay" : "sets " + Label(t[0]) + " and fills its decay"));
        b.addEventListener("click", function(){ ApplyTpl(t); });
        grid.appendChild(b);
    }
    function AllTemplates() { return (PICK.TEMPLATES || []).filter(function(t){ return LABEL[t[0]] !== undefined && t[1].every(function(d){ return LABEL[d] !== undefined; }); }); }
    function FillBody()
    {
        [].forEach.call(popTabs.children, function(b){ b.classList.toggle("active", !popSearch.value && b.dataset.tab === activeTab); });
        popBody.innerHTML="";
        var q=popSearch.value.trim(), cur=CurG(), templates=AllTemplates();
        if(ps.mode === "init")
        {
            Section("Initial particle");
            var ig=Grid();
            INITIAL.forEach(function(g){ PickItem(ig, g, cur); });
            return;
        }
        if(ps.mode === "chooser")
        {
            Section("How does " + Label(cur) + " decay?");
            var cg=Grid("tpl");
            templates.filter(function(t){ return t[0] === cur; }).forEach(function(t){ TplItem(cg, t); });
            var c=El("button", "rf-pick-item tpl custom");
            c.type="button";
            c.innerHTML='<span class="n">Custom</span><span class="s">empty decay: add the particles yourself</span>';
            c.addEventListener("click", function(){
                var m=Clone(model), path=ps.path.slice();
                NodeAt(m, path).decay=[];
                Commit(m);
                OpenPop({ key:"add:" + path.join("."), mode:"add", ppath:path });
            });
            cg.appendChild(c);
            return;
        }
        if(q)
        {
            var hits=Rank(q, GIDS), parents=Rank(q, templates.map(function(t){ return t[0]; }).filter(function(g, i, a){ return a.indexOf(g) === i; }));
            var tHits=[];
            parents.forEach(function(g){ templates.forEach(function(t){ if(t[0] === g) tHits.push(t); }); });
            if(hits.length)
            {
                Section("Particles");
                var hg=Grid();
                hits.forEach(function(g){ PickItem(hg, g, cur); });
            }
            if(tHits.length)
            {
                Section("Decays");
                var tg=Grid("tpl");
                tHits.forEach(function(t){ TplItem(tg, t); });
            }
            if(!hits.length && !tHits.length)
                popBody.appendChild(El("div", "rf-pick-empty", "Nothing matches \u201C" + q + "\u201D."));
            return;
        }
        if(activeTab === "decays")
        {
            var mine=templates.filter(function(t){ return t[0] === cur; });
            if(mine.length)
            {
                Section("Decays of " + Label(cur));
                var mg=Grid("tpl");
                mine.forEach(function(t){ TplItem(mg, t); });
            }
            Section(mine.length ? "Other common decays" : "Common decays");
            var og=Grid("tpl");
            templates.filter(function(t){ return t[0] !== cur; }).forEach(function(t){ TplItem(og, t); });
            return;
        }
        if(activeTab === "common")
        {
            var recent=Recent().filter(function(g){ return LABEL[g] !== undefined; });
            if(recent.length)
            {
                Section("Recently used");
                var rg=Grid();
                recent.forEach(function(g){ PickItem(rg, g, cur); });
            }
            Section("Common");
            var mg2=Grid();
            (PICK.COMMON || []).filter(function(g){ return LABEL[g] !== undefined; }).forEach(function(g){ PickItem(mg2, g, cur); });
            return;
        }
        Section(TABS.filter(function(t){ return t[0] === activeTab; })[0][1]);
        var lg=Grid();
        GIDS.filter(function(g){ return (PICK.META[g] || ["meson"])[0] === activeTab; }).forEach(function(g){ PickItem(lg, g, cur); });
    }
    function FillFlags()
    {
        popFlags.innerHTML="";
        popFlags.hidden=ps.mode === "init" || ps.mode === "chooser";
        if(popFlags.hidden)
            return;
        var flag=ps.mode === "add" ? addFlag : NodeAt(model, ps.path).flag;
        popFlags.appendChild(El("span", "lab", ps.mode === "add" ? "Next particle" : "Flags"));
        [[1, "Missing (m)"], [2, "Not mass constrained (M)"]].forEach(function(f){
            var b=El("button", "", f[1]);
            b.type="button";
            b.dataset.flag=f[0];
            b.setAttribute("aria-pressed", String(flag === f[0]));
            b.addEventListener("click", function(){
                if(ps.mode === "add")
                    addFlag=addFlag === f[0] ? 0 : f[0];
                else
                {
                    var m=Clone(model), n=NodeAt(m, ps.path);
                    n.flag=n.flag === f[0] ? 0 : f[0];
                    Commit(m);
                    Say(Label(n.g) + (n.flag === 1 ? " marked missing" : n.flag === 2 ? " marked not mass constrained" : " flags cleared"));
                }
                FillFlags();
                PlacePop();
                popFlags.querySelector('[data-flag="' + f[0] + '"]').focus();
            });
            popFlags.appendChild(b);
        });
        if(ps.mode === "edit")
        {
            var rm=El("button", "rm", "Remove");
            rm.type="button";
            rm.addEventListener("click", function(){ Remove(ps.path); });
            popFlags.appendChild(rm);
        }
    }
    function Kids(list) { return list.map(function(g){ return { g:g, flag:0, decay:null }; }); }
    function StayOpen()
    {
        // adding stays open so several particles can be added in a row
        addFlag=0;
        popSearch.value="";
        FillBody();
        FillFlags();
        PlacePop();
        popSearch.focus();
    }
    function Pick(g)
    {
        var m=Clone(model), key=ps.key, mode=ps.mode;
        Remember(g);
        if(mode === "init")
            m.init[ps.ix]=g;
        else if(mode === "edit")
            NodeAt(m, ps.path).g=g;
        else
            ListAt(m, ps.ppath).push({ g:g, flag:addFlag, decay:null });
        if(mode === "add")
        {
            Commit(m);
            StayOpen();
        }
        else
        {
            ClosePop();
            Commit(m, key);
        }
        Say((mode === "add" ? "Added " : "Set ") + Label(g));
    }
    function ApplyTpl(t)
    {
        var m=Clone(model), key=ps.key, mode=ps.mode;
        Remember(t[0]);
        if(mode === "add")
        {
            ListAt(m, ps.ppath).push({ g:t[0], flag:addFlag, decay:Kids(t[1]) });
            Commit(m);
            StayOpen();
        }
        else
        {
            var n=NodeAt(m, ps.path);
            n.g=t[0];
            n.decay=Kids(t[1]);
            ClosePop();
            Commit(m, key);
        }
        Say(Label(t[0]) + " decays to " + t[1].map(Label).join(" "));
    }

    /* ---- right-click / long-press chip menu ---- */
    var menu=null, menuKey=null, menuY=0;
    function BuildMenu()
    {
        menu=El("div", "rf-tri-menu");
        menu.setAttribute("role", "menu");
        menu.hidden=true;
        menu.innerHTML='<div class="rf-tri-head"></div>'
            + '<button type="button" role="menuitemcheckbox" data-act="1" style="--c:#d9534f">Missing (m)</button>'
            + '<button type="button" role="menuitemcheckbox" data-act="2" style="--c:#8e44ad">Not mass constrained (M)</button>'
            + '<button type="button" role="menuitemcheckbox" data-act="decay">Decays</button>'
            + '<button type="button" role="menuitem" data-act="remove" style="--c:var(--danger)">Remove</button>';
        document.body.appendChild(menu);
        menu.addEventListener("click", function(e){
            var b=e.target.closest("button");
            if(!b || !menuKey)
                return;
            var key=menuKey, path=KeyPath(key), act=b.dataset.act;
            CloseMenu();
            var m=Clone(model), n=NodeAt(m, path);
            if(act === "remove")
                return Remove(path);
            if(act === "decay")
            {
                if(n.decay)
                {
                    n.decay=null;
                    Commit(m, key);
                }
                else if(TemplatesFor(n.g).length)
                    OpenPop({ key:key, mode:"chooser", path:path });
                else
                {
                    n.decay=[];
                    Commit(m);
                    OpenPop({ key:"add:" + path.join("."), mode:"add", ppath:path });
                }
                return;
            }
            var f=parseInt(act, 10);
            n.flag=n.flag === f ? 0 : f;
            Commit(m, key);
            Say(Label(n.g) + (n.flag === 1 ? " marked missing" : n.flag === 2 ? " marked not mass constrained" : " flags cleared"));
        });
        menu.addEventListener("keydown", function(e){
            var bs=[].slice.call(menu.querySelectorAll("button")), i=bs.indexOf(document.activeElement);
            if(e.key === "Escape")
            {
                e.preventDefault();
                var k=menuKey;
                CloseMenu();
                Focus(k);
            }
            else if(e.key === "ArrowDown" || e.key === "ArrowUp")
            {
                e.preventDefault();
                bs[(i + (e.key === "ArrowDown" ? 1 : -1) + bs.length) % bs.length].focus();
            }
        });
        document.addEventListener("mousedown", function(e){ if(!menu.hidden && !menu.contains(e.target)) CloseMenu(); });
        // layout reflows (diagram re-render) fire scroll events too, so only close on a real scroll
        window.addEventListener("scroll", function(){ if(!menu.hidden && Math.abs(window.scrollY - menuY) > 30) CloseMenu(); });
    }
    function OpenMenu(key, x, y)
    {
        ClosePop();
        if(!menu)
            BuildMenu();
        menuKey=key;
        var n=NodeAt(model, KeyPath(key)), chip=tree.querySelector('[data-key="' + key + '"]');
        if(!x && !y && chip)
        {
            var r=chip.getBoundingClientRect();
            x=r.left;
            y=r.bottom;
        }
        menu.querySelector(".rf-tri-head").textContent=Label(n.g);
        [].forEach.call(menu.querySelectorAll("button[role=menuitemcheckbox]"), function(b){
            var on=b.dataset.act === "decay" ? !!n.decay : n.flag === parseInt(b.dataset.act, 10);
            b.classList.toggle("on", on);
            b.setAttribute("aria-checked", String(on));
        });
        menu.hidden=false;
        menuY=window.scrollY;
        menu.style.left=Math.max(8, Math.min(x + 2, window.innerWidth - menu.offsetWidth - 8)) + "px";
        menu.style.top=(y + 2 + menu.offsetHeight > window.innerHeight - 8 ? Math.max(8, y - menu.offsetHeight) : y + 2) + "px";
        menu.querySelector("button").focus({ preventScroll:true });
    }
    function CloseMenu() { if(menu) menu.hidden=true; menuKey=null; }
    function ProductChip(el) { var b=el && el.closest && el.closest("[data-key^='chip:']"); return b && !/^chip:i/.test(b.dataset.key) ? b : null; }
    function BindMenu()
    {
        tree.addEventListener("dblclick", function(e){
            var b=ProductChip(e.target);
            if(!b)
                return;
            e.preventDefault();
            OpenPop({ key:b.dataset.key, mode:"chooser", path:KeyPath(b.dataset.key) });
        });
        tree.addEventListener("contextmenu", function(e){
            var b=ProductChip(e.target);
            if(!b)
                return;
            e.preventDefault();
            OpenMenu(b.dataset.key, e.clientX, e.clientY);
        });
        var lp={ timer:null, fired:false };
        tree.addEventListener("touchstart", function(e){
            var b=ProductChip(e.target), t=e.touches[0];
            if(!b)
                return;
            lp.fired=false;
            clearTimeout(lp.timer);
            lp.timer=setTimeout(function(){ lp.fired=true; OpenMenu(b.dataset.key, t.clientX, t.clientY); }, 550);
        }, { passive:true });
        tree.addEventListener("touchmove", function(){ clearTimeout(lp.timer); }, { passive:true });
        tree.addEventListener("touchend", function(e){
            clearTimeout(lp.timer);
            // stops the click that would open the picker
            if(lp.fired)
            {
                e.preventDefault();
                lp.fired=false;
            }
        });
    }

    function RenderAll(focusKey)
    {
        if(CHIPS)
            RenderChips();
        if(TEXT && document.activeElement !== text)
            SetText();
        if(focusKey)
            Focus(focusKey);
        if(pop && !pop.hidden)
            PlacePop();
    }

    jQuery(function(){
        BuildPanel();
        model=Read();
        RenderAll();
        var levels=document.getElementById("DecayLevels");
        new MutationObserver(function(){ setTimeout(Sync, 0); }).observe(levels, { childList:true, subtree:true, attributes:true, attributeFilter:["state"] });
        levels.addEventListener("change", function(){ setTimeout(Sync, 0); });
        levels.addEventListener("click", function(){ setTimeout(Sync, 0); });
    });
})();
