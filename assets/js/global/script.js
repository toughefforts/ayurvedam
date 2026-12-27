/* =========================================================
   DOM READY HELPER
========================================================= */
function onReady(fn) {
  if (document.readyState !== "loading") {
    fn();
  } else {
    document.addEventListener("DOMContentLoaded", fn);
  }
}

/* =========================================================
   MOBILE NAVBAR / HAMBURGER TOGGLE (FIXED)
========================================================= */
function toggleMenu(event) {
  event.stopPropagation(); // IMPORTANT: stop bubbling

  const menu = document.getElementById("navMenu");
  const burger = document.querySelector(".hamburger");

  if (!menu || !burger) return;

  menu.classList.toggle("active");
  burger.classList.toggle("active");
}

/* =========================================================
   CLOSE MENU ON LINK CLICK / OUTSIDE CLICK (FIXED)
========================================================= */
onReady(() => {
  document.addEventListener("click", (e) => {
    const menu = document.getElementById("navMenu");
    const burger = document.querySelector(".hamburger");

    if (!menu || !burger) return;

    const clickedNavLink = e.target.closest(".nav-link");
    const clickedBurger = e.target.closest(".hamburger");

    /* If hamburger clicked → do nothing (toggle already handled) */
    if (clickedBurger) return;

    /* If nav link clicked → close menu */
    if (clickedNavLink) {
      menu.classList.remove("active");
      burger.classList.remove("active");
      return;
    }

    /* Click outside menu → close */
    if (!menu.contains(e.target)) {
      menu.classList.remove("active");
      burger.classList.remove("active");
    }
  });
});

/* =========================================================
   TYPEWRITER EFFECT (SAFE + REUSABLE)
========================================================= */
onReady(() => {
  const textElement = document.getElementById("typewriter-text");
  if (!textElement) return;

  const fullText = "Welcome to ";
  const greenText = "AyurVedam";
  const typingSpeed = 120;
  let index = 0;

  function typeWriter() {
    if (index <= fullText.length + greenText.length) {
      const plain =
        index <= fullText.length
          ? fullText.slice(0, index)
          : fullText;

      const green =
        index > fullText.length
          ? greenText.slice(0, index - fullText.length)
          : "";

      textElement.innerHTML =
        plain + (green ? `<span class="green-text">${green}</span>` : "");

      index++;
      setTimeout(typeWriter, typingSpeed);
    } else {
      setTimeout(() => {
        index = 0;
        textElement.innerHTML = "";
        typeWriter();
      }, 2000);
    }
  }

  typeWriter();
});

/* =========================================================
   APPOINTMENT FORM (SAFE DELEGATION)
========================================================= */
onReady(() => {
  document.addEventListener("submit", (e) => {
    const form = e.target.closest(".appointment-form form");
    if (!form) return;

    e.preventDefault();
    alert("Appointment Request Sent!");
    form.reset();
  });
});

/* =========================================================
   3D TILT EFFECT (PERFORMANCE FRIENDLY)
========================================================= */
onReady(() => {
  document.addEventListener("mousemove", (e) => {
    const card = e.target.closest(
      ".department, .blog-card, .testimonial-card, .flip-card"
    );
    if (!card) return;

    const rect = card.getBoundingClientRect();
    const x = e.clientX - rect.left;
    const y = e.clientY - rect.top;

    const centerX = rect.width / 2;
    const centerY = rect.height / 2;

    const rotateX = -(y - centerY) / 15;
    const rotateY = (x - centerX) / 15;

    card.style.transform =
      `rotateX(${rotateX}deg) rotateY(${rotateY}deg)`;
  });

  document.addEventListener(
    "mouseleave",
    (e) => {
      const card = e.target.closest(
        ".department, .blog-card, .testimonial-card, .flip-card"
      );
      if (!card) return;

      card.style.transform = "rotateX(0deg) rotateY(0deg)";
    },
    true
  );
});

/* =========================================================
   VIDEO TESTIMONIAL – PLAY INSIDE CARD + RESET ON END
========================================================= */
onReady(() => {
  const cards = document.querySelectorAll(".video-card");

  if (!cards.length) return;

  cards.forEach(card => {
    card.addEventListener("click", () => {
      const videoUrl = card.dataset.video;
      if (!videoUrl) return;

      /* Stop all other videos */
      cards.forEach(c => {
        if (c !== card) resetCard(c);
      });

      /* If already playing, do nothing */
      if (card.classList.contains("playing")) return;

      let videoElement;

      /* Detect YouTube or MP4 */
      if (videoUrl.includes("youtube") || videoUrl.includes("embed")) {
        videoElement = document.createElement("iframe");
        videoElement.src = videoUrl + "?autoplay=1";
        videoElement.allow = "autoplay; encrypted-media";
        videoElement.allowFullscreen = true;
      } else {
        videoElement = document.createElement("video");
        videoElement.src = videoUrl;
        videoElement.controls = true;
        videoElement.autoplay = true;

        /* 🔑 WHEN VIDEO ENDS → RESTORE IMAGE */
        videoElement.addEventListener("ended", () => {
          resetCard(card);
        });
      }

      /* Add video inside card */
      card.appendChild(videoElement);
      card.classList.add("playing");
    });
  });

  /* RESET CARD TO IMAGE STATE */
  function resetCard(card) {
    card.classList.remove("playing");
    const media = card.querySelector("video, iframe");
    if (media) media.remove();
  }
});


