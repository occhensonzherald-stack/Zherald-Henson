(function () {

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  /* Loading screen: animated ZH mark, progress bar, then a curtain exit. */
  const loader = $("#loader");

  const finishLoading = () => {

    document.body.classList.remove("loading");

    try { sessionStorage.setItem("zh-loaded", "3"); } catch (err) { }

    if (!loader) return;

    loader.classList.add("done");

    const remove = () => loader.remove();

    loader.addEventListener("transitionend", e => {
      if (e.target === loader && e.propertyName === "transform") remove();
    });

    setTimeout(remove, 1400);
    (function () {
      if ("scrollRestoration" in history) {
        history.scrollRestoration = "manual";
      }

      if (location.hash) {
        history.replaceState(null, "", location.pathname + location.search);
      }

      const goToHome = () => {
        window.scrollTo({ top: 0, left: 0, behavior: "auto" });
      };

      window.addEventListener("load", goToHome, { once: true });
      window.addEventListener("pageshow", goToHome, { once: true });

    })();

  };

  if (loader) {

    const bar = $(".loader-bar span", loader);
    const pct = $(".loader-pct", loader);

    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    let seen = false;
    try { seen = sessionStorage.getItem("zh-loaded") === "1"; } catch (err) { }

    /* Long enough to play the logo animation; shorter on repeat visits. */
    const MIN = reduce ? 0 : seen ? 700 : 1800;
    const MAX = 6000;
    const start = performance.now();

    let loaded = document.readyState === "complete";
    let progress = 0;

    if (!loaded) {
      window.addEventListener("load", () => { loaded = true; }, { once: true });
    }

    const tick = now => {

      const elapsed = now - start;
      const ready = (loaded && elapsed >= MIN) || elapsed > MAX;
      const target = ready ? 100 : Math.min(90, (elapsed / Math.max(MIN, 1)) * 90);

      progress = reduce ? target : progress + (target - progress) * .14;

      if (ready && progress > 99.4) progress = 100;

      bar.style.transform = "scaleX(" + (progress / 100) + ")";
      pct.textContent = Math.round(progress) + "%";

      if (progress < 100) {
        requestAnimationFrame(tick);
      } else {
        setTimeout(finishLoading, 220);
      }

    };

    requestAnimationFrame(tick);

  } else {
    document.body.classList.remove("loading");
  }

  /* Logo: a quick spin when clicked. */
  const logoMark = $(".logo-mark");

  if (logoMark) {

    const logoLink = logoMark.closest("a");

    if (logoLink) {
      logoLink.addEventListener("click", () => {
        logoMark.classList.remove("spin");
        void logoMark.offsetWidth;
        logoMark.classList.add("spin");
      });
    }

    logoMark.addEventListener("animationend", e => {
      if (e.animationName === "logoSpin") logoMark.classList.remove("spin");
    });

  }

  const year = $("#yr");
  if (year) year.textContent = new Date().getFullYear();

  /* Photo slots: keep the placeholder until an image is available. */
  $$(".slot").forEach(slot => {

    const img = $("img", slot);
    const picker = $(".ph .btn", slot);

    if (!img || !picker) return;

    const show = () => {
      img.hidden = false;
      slot.classList.add("has-img");
    };

    const fail = () => {
      img.hidden = true;
      slot.classList.remove("has-img");
    };

    img.addEventListener("load", show);
    img.addEventListener("error", fail);

    if (img.complete && img.naturalWidth) show();
    else if (img.complete) fail();

    picker.addEventListener("click", () => {

      const input = document.createElement("input");

      input.type = "file";
      input.accept = "image/*";

      input.addEventListener("change", () => {

        const file = input.files && input.files[0];

        if (file) {
          img.src = URL.createObjectURL(file);
        }

      });

      input.click();

    });

  });

  /* Accessible mobile navigation. */
  const menu = $(".menu");
  const links = $("#links");

  if (menu && links) {

    const setMenu = open => {

      links.classList.toggle("open", open);

      menu.setAttribute("aria-expanded", String(open));

    };

    menu.addEventListener("click", () => {
      setMenu(!links.classList.contains("open"));
    });

    links.addEventListener("click", e => {

      if (e.target.closest("a")) {
        setMenu(false);
      }

    });

    document.addEventListener("keydown", e => {

      if (e.key === "Escape") {
        setMenu(false);
      }

    });

  }

  /* Active navigation section. */
  const navLinks = $$(".links a");

  if ("IntersectionObserver" in window) {

    const spy = new IntersectionObserver(entries => {

      entries.forEach(entry => {

        if (entry.isIntersecting) {

          navLinks.forEach(a => {

            a.classList.toggle(
              "active",
              a.getAttribute("href") === "#" + entry.target.id
            );

          });

        }

      });

    }, {
      rootMargin: "-45% 0px -50% 0px"
    });

    $$("main section").forEach(section => {
      spy.observe(section);
    });

    /* Reveal elements as they enter the viewport. */
    const reveal = new IntersectionObserver(entries => {

      entries.forEach(entry => {

        if (entry.isIntersecting) {

          entry.target.classList.add("in");

          reveal.unobserve(entry.target);

        }

      });

    }, {
      threshold: 0,
      rootMargin: "0px 0px -6% 0px"
    });

    $$(".reveal").forEach(el => {
      reveal.observe(el);
    });

  } else {

    $$(".reveal").forEach(el => {
      el.classList.add("in");
    });

  }

  /* Contact form: validate locally, then prepare a Gmail message. */
  const form = $("#contact-form");

  if (form) {

    const TO = "occ.henson.zherald@gmail.com";

    const note = $(".form-note", form);

    const rules = {

      name: value =>
        value.trim().length >= 2 ||
        "Please enter your full name.",

      email: value =>
        /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value.trim()) ||
        "Please enter a valid email address.",

      subject: value =>
        value.trim().length >= 3 ||
        "Please add a subject.",

      message: value =>
        value.trim().length >= 10 ||
        "Your message should be at least 10 characters."

    };

    const fields = $$("input[name], textarea[name]", form)
      .filter(el => rules[el.name]);

    const validate = el => {

      const result = rules[el.name](el.value);

      const valid = result === true;

      const box = el.closest(".field");

      box.classList.toggle("invalid", !valid);

      el.setAttribute("aria-invalid", String(!valid));

      $(".err", box).textContent = valid ? "" : result;

      return valid;

    };

    const say = (type, message) => {

      note.className = "form-note" + (type ? " " + type : "");

      note.textContent = message;

    };

    fields.forEach(el => {

      el.addEventListener("blur", () => {

        if (el.value) {
          validate(el);
        }

      });

      el.addEventListener("input", () => {

        if (el.closest(".field").classList.contains("invalid")) {
          validate(el);
        }

      });

    });

    form.addEventListener("submit", event => {

      event.preventDefault();

      say("", "");

      const invalid = fields.filter(el => !validate(el));

      if (invalid.length) {

        invalid[0].focus();

        say("error", "Please review the highlighted fields.");

        return;

      }

      if (form.elements._gotcha && form.elements._gotcha.value) {
        return;
      }

      const data = Object.fromEntries(
        fields.map(el => [el.name, el.value.trim()])
      );

      const body =
        "Name: " + data.name +
        "\nEmail: " + data.email +
        "\n\n" + data.message;

      const url =
        "https://mail.google.com/mail/?view=cm&to=" +
        encodeURIComponent(TO) +
        "&su=" +
        encodeURIComponent(data.subject) +
        "&body=" +
        encodeURIComponent(body);

      window.open(url, "_blank", "noopener");

      say(
        "success",
        "Gmail opened with your message ready. Review it and press Send to deliver it."
      );

    });

  }

})();

/* Glass add-ons: sliding nav pill, nav icons, cursor spotlight. */
(function () {
  const links = document.getElementById("links");
  if (!links) return;
  const anchors = [...links.querySelectorAll("a")];

  const icons = { "#home": "fa-house", "#about": "fa-user", "#skills": "fa-code", "#projects": "fa-folder-open", "#contact": "fa-envelope" };
  anchors.forEach(a => {
    const ic = icons[a.getAttribute("href")];
    if (ic && !a.querySelector("i")) {
      const i = document.createElement("i");
      i.className = "fa-solid " + ic;
      i.setAttribute("aria-hidden", "true");
      a.prepend(i);
    }
  });

  const pill = document.createElement("span");
  pill.className = "nav-pill";
  links.prepend(pill);

  let last = null;
  function move() {
    const a = links.querySelector("a.active");
    if (!a || !a.offsetWidth) return;
    pill.style.width = a.offsetWidth + "px";
    pill.style.height = a.offsetHeight + "px";
    pill.style.transform = "translate(" + a.offsetLeft + "px," + a.offsetTop + "px)";
    if (last && last !== a) {
      pill.classList.remove("moving"); void pill.offsetWidth; pill.classList.add("moving");
    }
    last = a;
  }

  /* henson.js toggles .active on scroll; follow it. */
  new MutationObserver(move).observe(links, { subtree: true, attributes: true, attributeFilter: ["class"] });
  window.addEventListener("resize", move);
  const menu = document.querySelector(".menu");
  if (menu) menu.addEventListener("click", () => setTimeout(move, 320));
  window.addEventListener("load", move);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(move);
  move();
  requestAnimationFrame(() => requestAnimationFrame(() => { move(); pill.classList.add("ready"); }));

  /* Spotlight that follows the cursor over glass cards. */
  document.querySelectorAll(".clay,.frame,.chip,.facts div").forEach(el => {
    el.classList.add("spot");
    el.addEventListener("pointermove", e => {
      const r = el.getBoundingClientRect();
      el.style.setProperty("--mx", (e.clientX - r.left) + "px");
      el.style.setProperty("--my", (e.clientY - r.top) + "px");
    });
  });
})();


/* Liquid glass: refraction filter works in Chromium browsers only. */
(function () {
  const chromium = !!(navigator.userAgentData && navigator.userAgentData.brands.some(b => /Chromium|Google Chrome|Microsoft Edge/.test(b.brand)));
  if (chromium) document.documentElement.classList.add("lg-refract");
})();