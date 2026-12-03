(function () {

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

   /* Loading screen */
  const pageLoader = $("#page-loader");

  const hideLoader = () => {
    if (!pageLoader) return;

    pageLoader.classList.add("is-hidden");
    pageLoader.setAttribute("aria-hidden", "true");
    document.body.classList.add("page-ready");
  };

  if (pageLoader) {
    window.setTimeout(hideLoader, 3000);
  }

  /* Current year */
  const year = $("#yr");
  if (year) year.textContent = new Date().getFullYear();

  /* Photo slots */
  $$(".slot").forEach(slot => {

    const img = $("img", slot);
    const picker = $(".ph .btn", slot);

    if (!img || !picker) return;

    const show = () => {
      img.hidden = false;
      slot.classList.add("has-img");
    };

    img.addEventListener("load", show);

    if (img.complete && img.naturalWidth) show();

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

  /* Mobile navigation */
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

  /* Active navigation section */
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

    /* Reveal elements */
    const reveal = new IntersectionObserver(entries => {

      entries.forEach(entry => {

        if (entry.isIntersecting) {
          entry.target.classList.add("in");
          reveal.unobserve(entry.target);
        }

      });

    }, {
      threshold: .12
    });

    $$(".reveal").forEach(el => {
      reveal.observe(el);
    });

  } else {

    $$(".reveal").forEach(el => {
      el.classList.add("in");
    });

  }

  /* Contact form */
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