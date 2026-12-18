/* =========================================================
   DriveX — Interactive 3D Showroom JavaScript
   Features:
   - Ambient Floating Particle Canvas
   - 3D Perspective Tilt + Specular Glare on Cards & Hero
   - Interactive Hero 3D Car Switcher
   - Full 3D Inspect Modal (Drag/Tilt/Angle/Studio Lights)
   - Animated KPI Count-Up Numbers
   - Live Cars Filtering, Sorting & Grid/Table Switcher
   - Live Reservation Price Calculator + 3D Car Preview
   - Reservations Status Filter & Customer Instant Search
   - Interactive Canvas Revenue Chart (Bar / Area Line)
   - Theme Toggle (Dark/Light), Mobile Nav & Toast Dismiss
   ========================================================= */

(function () {
    "use strict";

    // Restore saved theme immediately
    try {
        const savedTheme = localStorage.getItem("drivex-theme");
        if (savedTheme === "light" || savedTheme === "dark") {
            document.documentElement.setAttribute("data-theme", savedTheme);
        }
    } catch (e) {}

    // Read data passed cleanly from PHP via body data-* attributes
    const parseJsonAttr = (name, fallback) => {
        try {
            const raw = document.body?.getAttribute(name);
            return raw ? JSON.parse(raw) : fallback;
        } catch (e) {
            return fallback;
        }
    };

    const DATA = {
        cars: parseJsonAttr("data-cars", []),
        report: parseJsonAttr("data-report", []),
        methods: parseJsonAttr("data-methods", []),
        page: document.body?.getAttribute("data-page") || "home"
    };
    const CAR_MAP = new Map((DATA.cars || []).map((c) => [c.plate_id, c]));

    const formatMoney = (val) => `${Math.round(Number(val) || 0).toLocaleString("en-US")} EGP`;

    const statusClass = (status) => {
        const s = String(status || "").toLowerCase().trim();
        if (["active", "returned", "paid"].includes(s)) return "status-success";
        if (s === "reserved") return "status-info";
        if (s === "picked up") return "status-warning";
        if (["out of service", "cancelled", "failed"].includes(s)) return "status-danger";
        return "status-neutral";
    };

    /* -------------------------------------------------------
       1. Theme Toggle (Dark / Light)
       ------------------------------------------------------- */
    const themeToggle = document.getElementById("themeToggle");
    if (themeToggle) {
        themeToggle.addEventListener("click", () => {
            const root = document.documentElement;
            const next = root.getAttribute("data-theme") === "light" ? "dark" : "light";
            root.setAttribute("data-theme", next);
            try { localStorage.setItem("drivex-theme", next); } catch (e) {}
            if (typeof window.__drivexRedrawChart === "function") {
                window.__drivexRedrawChart();
            }
        });
    }

    /* -------------------------------------------------------
       2. Sticky Navbar Shadow & Mobile Menu Drawer
       ------------------------------------------------------- */
    const navbar = document.getElementById("navbar");
    if (navbar) {
        window.addEventListener("scroll", () => {
            navbar.classList.toggle("scrolled", window.scrollY > 12);
        }, { passive: true });
    }

    const mobileMenuBtn = document.getElementById("mobileMenuBtn");
    const navLinks = document.getElementById("navLinks");
    if (mobileMenuBtn && navLinks) {
        mobileMenuBtn.addEventListener("click", () => {
            const open = navLinks.classList.toggle("open");
            mobileMenuBtn.setAttribute("aria-expanded", String(open));
        });
        document.addEventListener("click", (e) => {
            if (!navLinks.contains(e.target) && !mobileMenuBtn.contains(e.target)) {
                navLinks.classList.remove("open");
                mobileMenuBtn.setAttribute("aria-expanded", "false");
            }
        });
    }

    /* -------------------------------------------------------
       3. Toast Notifications Auto-Dismiss
       ------------------------------------------------------- */
    document.querySelectorAll(".toast").forEach((toast) => {
        const close = () => {
            toast.classList.add("hiding");
            setTimeout(() => toast.remove(), 300);
        };
        const btn = toast.querySelector(".toast-close");
        if (btn) btn.addEventListener("click", close);
        const delay = Number(toast.dataset.autohide || 5500);
        if (delay > 0) setTimeout(close, delay);
    });

    /* -------------------------------------------------------
       4. Scroll Reveal Observer
       ------------------------------------------------------- */
    const revealEls = document.querySelectorAll(".reveal");
    if ("IntersectionObserver" in window && revealEls.length) {
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add("visible");
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.1 });
        revealEls.forEach((el) => io.observe(el));
    } else {
        revealEls.forEach((el) => el.classList.add("visible"));
    }

    /* -------------------------------------------------------
       5. Animated Stat Counters
       ------------------------------------------------------- */
    document.querySelectorAll("[data-count]").forEach((el) => {
        const target = Number(el.dataset.count) || 0;
        const suffix = el.dataset.suffix || "";
        const duration = 1100;
        const start = performance.now();

        const tick = (now) => {
            const p = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - p, 3);
            const current = Math.round(target * eased);
            el.textContent = `${current.toLocaleString("en-US")}${suffix}`;
            if (p < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    });

    /* -------------------------------------------------------
       6. Ambient Floating Particle Canvas
       ------------------------------------------------------- */
    const bgCanvas = document.getElementById("bgParticles");
    if (bgCanvas && !window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        const ctx = bgCanvas.getContext("2d");
        let w = 0, h = 0;
        let particles = [];

        const resize = () => {
            w = bgCanvas.width = window.innerWidth;
            h = bgCanvas.height = window.innerHeight;
            const count = Math.min(48, Math.floor((w * h) / 28000));
            particles = Array.from({ length: count }, () => ({
                x: Math.random() * w,
                y: Math.random() * h,
                r: Math.random() * 1.8 + 0.6,
                vx: (Math.random() - 0.5) * 0.28,
                vy: (Math.random() - 0.5) * 0.28,
                a: Math.random() * 0.45 + 0.15
            }));
        };
        resize();
        window.addEventListener("resize", resize, { passive: true });

        const draw = () => {
            ctx.clearRect(0, 0, w, h);
            const isLight = document.documentElement.getAttribute("data-theme") === "light";
            const dotRgb = isLight ? "37, 99, 235" : "0, 229, 255";

            for (let i = 0; i < particles.length; i++) {
                const p = particles[i];
                p.x += p.vx;
                p.y += p.vy;
                if (p.x < 0) p.x = w;
                if (p.x > w) p.x = 0;
                if (p.y < 0) p.y = h;
                if (p.y > h) p.y = 0;

                ctx.beginPath();
                ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                ctx.fillStyle = `rgba(${dotRgb}, ${p.a * (isLight ? 0.5 : 0.75)})`;
                ctx.fill();

                for (let j = i + 1; j < particles.length; j++) {
                    const q = particles[j];
                    const dx = p.x - q.x;
                    const dy = p.y - q.y;
                    const dist = Math.hypot(dx, dy);
                    if (dist < 130) {
                        ctx.beginPath();
                        ctx.moveTo(p.x, p.y);
                        ctx.lineTo(q.x, q.y);
                        ctx.strokeStyle = `rgba(${dotRgb}, ${(1 - dist / 130) * (isLight ? 0.08 : 0.12)})`;
                        ctx.lineWidth = 0.8;
                        ctx.stroke();
                    }
                }
            }
            requestAnimationFrame(draw);
        };
        requestAnimationFrame(draw);
    }

    /* -------------------------------------------------------
       7. 3D Perspective Tilt + Specular Glare
       ------------------------------------------------------- */
    const attachTilt = (card) => {
        if (!card || window.matchMedia("(pointer: coarse)").matches) return;
        const maxTilt = Number(card.dataset.maxTilt || 8);

        card.addEventListener("mousemove", (e) => {
            const rect = card.getBoundingClientRect();
            const px = (e.clientX - rect.left) / rect.width;
            const py = (e.clientY - rect.top) / rect.height;
            const rx = (0.5 - py) * maxTilt * 1.4;
            const ry = (px - 0.5) * maxTilt * 1.8;

            card.style.transform = `perspective(1000px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) translateZ(6px)`;
            card.style.setProperty("--gx", `${(px * 100).toFixed(1)}%`);
            card.style.setProperty("--gy", `${(py * 100).toFixed(1)}%`);
        });

        card.addEventListener("mouseleave", () => {
            card.style.transform = "perspective(1000px) rotateX(0deg) rotateY(0deg) translateZ(0)";
        });
    };

    document.querySelectorAll(".tilt-card").forEach(attachTilt);

    /* -------------------------------------------------------
       8. Hero 3D Car Switcher
       ------------------------------------------------------- */
    const heroImg = document.getElementById("heroCarImg");
    const heroBrand = document.getElementById("heroCarBrand");
    const heroModel = document.getElementById("heroCarModel");
    const heroType = document.getElementById("heroCarType");
    const heroPrice = document.getElementById("heroCarPrice");
    const heroInspectBtn = document.getElementById("heroInspectBtn");
    const switchChips = document.querySelectorAll(".switch-chip");

    if (heroImg && switchChips.length) {
        let activeIdx = 0;
        let autoTimer = null;

        const activateChip = (chip) => {
            switchChips.forEach((c) => c.classList.remove("active"));
            chip.classList.add("active");
            heroImg.classList.add("switching");

            setTimeout(() => {
                heroImg.src = chip.dataset.heroSrc || "assets/hero-car.jpg";
                if (heroBrand) heroBrand.textContent = chip.dataset.heroBrand || "";
                if (heroModel) heroModel.textContent = chip.dataset.heroModel || "";
                if (heroType) heroType.textContent = chip.dataset.heroType || "";
                if (heroPrice) heroPrice.textContent = chip.dataset.heroPrice || "";
                if (heroInspectBtn) heroInspectBtn.dataset.plate = chip.dataset.heroPlate || "";
                heroImg.classList.remove("switching");
            }, 190);
        };

        switchChips.forEach((chip, idx) => {
            chip.addEventListener("click", () => {
                activeIdx = idx;
                activateChip(chip);
                if (autoTimer) clearInterval(autoTimer);
            });
        });

        autoTimer = setInterval(() => {
            activeIdx = (activeIdx + 1) % switchChips.length;
            activateChip(switchChips[activeIdx]);
        }, 5500);

        if (heroInspectBtn) {
            heroInspectBtn.addEventListener("click", () => {
                const plate = heroInspectBtn.dataset.plate;
                if (plate) openCarModal(plate);
            });
        }
    }

    /* -------------------------------------------------------
       9. 3D Car Inspect Modal (Interactive Rotation + Lighting)
       ------------------------------------------------------- */
    const carModal = document.getElementById("carModal");
    const modal3dStage = document.getElementById("modal3dStage");
    const modalImgWrap = document.getElementById("modalImgWrap");
    const modalGlow = document.getElementById("modalGlow");
    const autoSpinBtn = document.getElementById("autoSpinBtn");
    let swayRaf = null;
    let swayActive = false;
    let dragging = false;
    let dragStartX = 0;
    let currentRotY = 0;
    let baseRotY = 0;

    const applyStageRotation = (ry, rx = 0) => {
        if (!modalImgWrap) return;
        const clampedY = Math.max(-18, Math.min(18, ry));
        const clampedX = Math.max(-8, Math.min(8, rx));
        modalImgWrap.style.transform = `perspective(1050px) rotateY(${clampedY.toFixed(2)}deg) rotateX(${clampedX.toFixed(2)}deg) scale(1.03)`;
    };

    const stopSway = () => {
        swayActive = false;
        if (autoSpinBtn) autoSpinBtn.classList.remove("active");
        if (swayRaf) cancelAnimationFrame(swayRaf);
        swayRaf = null;
    };

    const startSway = () => {
        swayActive = true;
        if (autoSpinBtn) autoSpinBtn.classList.add("active");
        const t0 = performance.now();
        const loop = (now) => {
            if (!swayActive) return;
            const t = (now - t0) / 1000;
            applyStageRotation(Math.sin(t * 1.4) * 14, Math.cos(t * 0.9) * 3.5);
            swayRaf = requestAnimationFrame(loop);
        };
        swayRaf = requestAnimationFrame(loop);
    };

    function openCarModal(plateId) {
        const car = CAR_MAP.get(plateId);
        if (!car || !carModal) return;

        document.getElementById("modalPlate").textContent = car.plate_id;
        document.getElementById("modalBrand").textContent = car.brand;
        document.getElementById("modalCarTitle").textContent = car.model;
        document.getElementById("modalPrice").textContent = formatMoney(car.price_per_day);
        document.getElementById("modalYear").textContent = car.year || "—";
        document.getElementById("modalColor").textContent = car.color || "—";
        document.getElementById("modalType").textContent = car.car_type || "—";
        document.getElementById("modalTrans").textContent = car.transmission || "—";
        document.getElementById("modalFuel").textContent = car.fuel_type || "—";
        document.getElementById("modalSeats").textContent = car.seats ? `${car.seats} Seats` : "—";
        document.getElementById("modalOffice").textContent = car.office_name || "Main Branch";
        document.getElementById("modalCarImg").src = car.image || "assets/hero-car.jpg";

        const st = document.getElementById("modalStatus");
        st.textContent = car.status;
        st.className = `status-pill ${statusClass(car.status)}`;

        const bookBtn = document.getElementById("modalBookBtn");
        const isActive = String(car.status).toLowerCase() === "active";
        if (isActive) {
            bookBtn.href = `index.php?page=reservations&plate=${encodeURIComponent(car.plate_id)}`;
            bookBtn.className = "btn btn-primary btn-lg btn-block";
            bookBtn.textContent = "Book This Vehicle";
        } else {
            bookBtn.removeAttribute("href");
            bookBtn.className = "btn btn-disabled btn-lg btn-block";
            bookBtn.textContent = "Currently Out of Service";
        }

        currentRotY = 0;
        baseRotY = 0;
        stopSway();
        applyStageRotation(0, 0);
        carModal.classList.remove("hidden");
        document.body.style.overflow = "hidden";
    }

    const closeCarModal = () => {
        if (!carModal) return;
        stopSway();
        carModal.classList.add("hidden");
        document.body.style.overflow = "";
    };

    document.addEventListener("click", (e) => {
        const trigger = e.target.closest(".js-inspect-car");
        if (trigger && trigger.dataset.plate) {
            openCarModal(trigger.dataset.plate);
        }
    });

    if (carModal) {
        document.getElementById("closeCarModal")?.addEventListener("click", closeCarModal);
        document.getElementById("modalCloseBtn2")?.addEventListener("click", closeCarModal);
        carModal.addEventListener("click", (e) => {
            if (e.target === carModal) closeCarModal();
        });
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && !carModal.classList.contains("hidden")) closeCarModal();
        });

        // Angle preset buttons
        carModal.querySelectorAll("[data-angle]").forEach((btn) => {
            btn.addEventListener("click", () => {
                stopSway();
                carModal.querySelectorAll("[data-angle]").forEach((b) => b.classList.remove("active"));
                btn.classList.add("active");
                currentRotY = Number(btn.dataset.angle) || 0;
                baseRotY = currentRotY;
                applyStageRotation(currentRotY, 0);
            });
        });

        // Auto sway toggle
        autoSpinBtn?.addEventListener("click", () => {
            if (swayActive) stopSway();
            else startSway();
        });

        // Studio lighting swatches
        carModal.querySelectorAll(".swatch").forEach((sw) => {
            sw.addEventListener("click", () => {
                carModal.querySelectorAll(".swatch").forEach((s) => s.classList.remove("active"));
                sw.classList.add("active");
                if (modalGlow) modalGlow.style.background = sw.dataset.glow;
            });
        });

        // Drag & cursor 3D tilt inside stage
        if (modal3dStage) {
            modal3dStage.addEventListener("pointerdown", (e) => {
                if (e.target.closest("button")) return;
                stopSway();
                dragging = true;
                dragStartX = e.clientX;
                modal3dStage.setPointerCapture(e.pointerId);
            });

            modal3dStage.addEventListener("pointermove", (e) => {
                const rect = modal3dStage.getBoundingClientRect();
                if (dragging) {
                    const delta = e.clientX - dragStartX;
                    currentRotY = baseRotY + delta * 0.1;
                    applyStageRotation(currentRotY, 0);
                } else if (!swayActive) {
                    const px = (e.clientX - rect.left) / rect.width - 0.5;
                    const py = (e.clientY - rect.top) / rect.height - 0.5;
                    applyStageRotation(baseRotY + px * 16, -py * 8);
                }
            });

            const endDrag = () => {
                if (dragging) {
                    dragging = false;
                    baseRotY = Math.max(-16, Math.min(16, currentRotY));
                }
            };
            modal3dStage.addEventListener("pointerup", endDrag);
            modal3dStage.addEventListener("pointercancel", endDrag);
        }
    }

    /* -------------------------------------------------------
       10. Cars Page: Live Filter, Sort & Grid/Table Toggle
       ------------------------------------------------------- */
    const carSearchInput = document.getElementById("carSearchInput");
    const statusFilter = document.getElementById("statusFilter");
    const sortCars = document.getElementById("sortCars");
    const typeButtons = document.querySelectorAll("#typeFilters .filter-chip");
    const carsGridView = document.getElementById("carsGridView");
    const carsTableView = document.getElementById("carsTableView");
    const carsTableBody = document.getElementById("carsTableBody");
    const carsResultMeta = document.getElementById("carsResultMeta");
    const carsEmptyState = document.getElementById("carsEmptyState");
    const viewGridBtn = document.getElementById("viewGridBtn");
    const viewTableBtn = document.getElementById("viewTableBtn");

    if (carsGridView && carsTableView) {
        let activeType = "all";

        const applyCarFilters = () => {
            const q = (carSearchInput?.value || "").trim().toLowerCase();
            const st = statusFilter?.value || "all";
            const sortMode = sortCars?.value || "default";

            const cards = Array.from(carsGridView.querySelectorAll(".js-car-item"));
            const rows = Array.from(carsTableBody.querySelectorAll(".js-car-row"));

            const sortFn = (a, b) => {
                if (sortMode === "price-asc") return Number(a.dataset.price) - Number(b.dataset.price);
                if (sortMode === "price-desc") return Number(b.dataset.price) - Number(a.dataset.price);
                if (sortMode === "year-desc") return Number(b.dataset.year) - Number(a.dataset.year);
                return 0;
            };

            if (sortMode !== "default") {
                cards.sort(sortFn).forEach((el) => carsGridView.appendChild(el));
                rows.sort(sortFn).forEach((el) => carsTableBody.appendChild(el));
            }

            let visible = 0;
            const match = (el) => {
                const okSearch = !q || (el.dataset.search || "").includes(q);
                const okType = activeType === "all" || el.dataset.type === activeType;
                const okStatus = st === "all" || el.dataset.status === st;
                return okSearch && okType && okStatus;
            };

            cards.forEach((el) => {
                const show = match(el);
                el.classList.toggle("hidden", !show);
                if (show) visible++;
            });
            rows.forEach((el) => el.classList.toggle("hidden", !match(el)));

            if (carsResultMeta) {
                carsResultMeta.innerHTML = `Showing <strong>${visible}</strong> vehicle${visible === 1 ? "" : "s"}`;
            }
            if (carsEmptyState) {
                carsEmptyState.classList.toggle("hidden", visible > 0);
            }
        };

        carSearchInput?.addEventListener("input", applyCarFilters);
        statusFilter?.addEventListener("change", applyCarFilters);
        sortCars?.addEventListener("change", applyCarFilters);

        typeButtons.forEach((btn) => {
            btn.addEventListener("click", () => {
                typeButtons.forEach((b) => b.classList.remove("active"));
                btn.classList.add("active");
                activeType = btn.dataset.type || "all";
                applyCarFilters();
            });
        });

        document.getElementById("resetCarFilters")?.addEventListener("click", () => {
            if (carSearchInput) carSearchInput.value = "";
            if (statusFilter) statusFilter.value = "all";
            if (sortCars) sortCars.value = "default";
            activeType = "all";
            typeButtons.forEach((b) => b.classList.toggle("active", b.dataset.type === "all"));
            applyCarFilters();
        });

        const setView = (mode) => {
            const isGrid = mode === "grid";
            carsGridView.classList.toggle("hidden", !isGrid);
            carsTableView.classList.toggle("hidden", isGrid);
            viewGridBtn?.classList.toggle("active", isGrid);
            viewTableBtn?.classList.toggle("active", !isGrid);
            try { localStorage.setItem("drivex-cars-view", mode); } catch (e) {}
        };

        viewGridBtn?.addEventListener("click", () => setView("grid"));
        viewTableBtn?.addEventListener("click", () => setView("table"));

        try {
            const savedView = localStorage.getItem("drivex-cars-view");
            if (savedView === "table") setView("table");
        } catch (e) {}
    }

    /* -------------------------------------------------------
       11. Reservations Page: Live Cost Calculator + 3D Preview
       ------------------------------------------------------- */
    const resCar = document.getElementById("resCar");
    const resStart = document.getElementById("resStart");
    const resEnd = document.getElementById("resEnd");
    const calcRate = document.getElementById("calcRate");
    const calcDays = document.getElementById("calcDays");
    const calcTotal = document.getElementById("calcTotal");
    const calcWarning = document.getElementById("calcWarning");
    const submitResBtn = document.getElementById("submitReservationBtn");

    if (resCar && resStart && resEnd) {
        const updateReservationPreview = () => {
            const plate = resCar.value;
            const car = CAR_MAP.get(plate);

            if (car) {
                const img = document.getElementById("previewImg");
                if (img) img.src = car.image || "assets/hero-car.jpg";
                document.getElementById("previewType").textContent = car.car_type || "Vehicle";
                document.getElementById("previewBrand").textContent = `${car.brand} • ${car.year}`;
                document.getElementById("previewModel").textContent = car.model;
                document.getElementById("previewPlate").textContent = car.plate_id;
                document.getElementById("previewTrans").textContent = car.transmission || "—";
                document.getElementById("previewFuel").textContent = car.fuel_type || "—";
                document.getElementById("previewSeats").textContent = car.seats ? `${car.seats} Seats` : "—";
                document.getElementById("previewOffice").textContent = car.office_name || "Main Branch";

                const st = document.getElementById("previewStatus");
                st.textContent = car.status;
                st.className = `status-pill ${statusClass(car.status)}`;
            }

            const price = car ? Number(car.price_per_day) : 0;
            if (calcRate) calcRate.textContent = `${formatMoney(price)} / day`;

            const d1 = resStart.value ? new Date(resStart.value + "T00:00:00") : null;
            const d2 = resEnd.value ? new Date(resEnd.value + "T00:00:00") : null;

            if (!d1 || !d2 || Number.isNaN(d1.getTime()) || Number.isNaN(d2.getTime())) {
                if (calcDays) calcDays.textContent = "—";
                if (calcTotal) calcTotal.textContent = "—";
                calcWarning?.classList.add("hidden");
                return;
            }

            const diffDays = Math.round((d2 - d1) / 86400000) + 1;
            if (diffDays <= 0) {
                if (calcDays) calcDays.textContent = "Invalid";
                if (calcTotal) calcTotal.textContent = "—";
                calcWarning?.classList.remove("hidden");
                if (submitResBtn) submitResBtn.disabled = true;
            } else {
                calcWarning?.classList.add("hidden");
                if (submitResBtn) submitResBtn.disabled = false;
                if (calcDays) calcDays.textContent = `${diffDays} day${diffDays === 1 ? "" : "s"}`;
                if (calcTotal) calcTotal.textContent = formatMoney(diffDays * price);
            }
        };

        resCar.addEventListener("change", updateReservationPreview);
        resStart.addEventListener("change", updateReservationPreview);
        resEnd.addEventListener("change", updateReservationPreview);
        updateReservationPreview();
    }

    // Reservations status filter
    const resFilterBtns = document.querySelectorAll("#resStatusFilters .filter-chip");
    if (resFilterBtns.length) {
        const resRows = document.querySelectorAll(".js-res-row");
        resFilterBtns.forEach((btn) => {
            btn.addEventListener("click", () => {
                resFilterBtns.forEach((b) => b.classList.remove("active"));
                btn.classList.add("active");
                const target = btn.dataset.resStatus || "all";
                resRows.forEach((row) => {
                    row.classList.toggle("hidden", target !== "all" && row.dataset.status !== target);
                });
            });
        });
    }

    /* -------------------------------------------------------
       12. Customers Page: Live Search
       ------------------------------------------------------- */
    const customerSearch = document.getElementById("customerSearch");
    if (customerSearch) {
        const rows = document.querySelectorAll(".js-customer-row");
        const meta = document.getElementById("customerCountMeta");
        customerSearch.addEventListener("input", () => {
            const q = customerSearch.value.trim().toLowerCase();
            let shown = 0;
            rows.forEach((row) => {
                const ok = !q || (row.dataset.search || "").includes(q);
                row.classList.toggle("hidden", !ok);
                if (ok) shown++;
            });
            if (meta) meta.textContent = `${shown} matching profile${shown === 1 ? "" : "s"}`;
        });
    }

    /* -------------------------------------------------------
       13. Reports Page: Interactive Canvas Revenue Chart
       ------------------------------------------------------- */
    const chartCanvas = document.getElementById("revenueChart");
    const chartTooltip = document.getElementById("chartTooltip");
    if (chartCanvas && Array.isArray(DATA.report)) {
        const ctx = chartCanvas.getContext("2d");
        let mode = "bar";
        let points = [];

        const drawChart = (animProgress = 1) => {
            const dpr = window.devicePixelRatio || 1;
            const rect = chartCanvas.parentElement.getBoundingClientRect();
            const width = Math.max(300, rect.width);
            const height = Math.max(240, rect.height);
            chartCanvas.width = width * dpr;
            chartCanvas.height = height * dpr;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const isLight = document.documentElement.getAttribute("data-theme") === "light";
            const gridColor = isLight ? "rgba(15,23,42,0.08)" : "rgba(148,163,184,0.14)";
            const textColor = isLight ? "#475569" : "#94a3b8";

            const rows = DATA.report;
            if (!rows.length) {
                ctx.fillStyle = textColor;
                ctx.font = "600 15px sans-serif";
                ctx.textAlign = "center";
                ctx.fillText("No paid payment records yet.", width / 2, height / 2);
                return;
            }

            const pad = { top: 28, right: 26, bottom: 44, left: 72 };
            const plotW = width - pad.left - pad.right;
            const plotH = height - pad.top - pad.bottom;
            const maxVal = Math.max(...rows.map((r) => Number(r.total) || 0), 100) * 1.18;

            // Grid lines & Y labels
            const steps = 4;
            ctx.font = "600 12px sans-serif";
            ctx.textAlign = "right";
            ctx.textBaseline = "middle";
            for (let i = 0; i <= steps; i++) {
                const y = pad.top + plotH - (i / steps) * plotH;
                const val = (i / steps) * maxVal;
                ctx.beginPath();
                ctx.moveTo(pad.left, y);
                ctx.lineTo(width - pad.right, y);
                ctx.strokeStyle = gridColor;
                ctx.lineWidth = 1;
                ctx.stroke();

                ctx.fillStyle = textColor;
                ctx.fillText(`${Math.round(val).toLocaleString()}`, pad.left - 12, y);
            }

            points = rows.map((r, i) => {
                const total = Number(r.total) || 0;
                const x = rows.length === 1
                    ? pad.left + plotW / 2
                    : pad.left + (i + 0.5) * (plotW / rows.length);
                const targetY = pad.top + plotH - (total / maxVal) * plotH;
                const y = pad.top + plotH - (pad.top + plotH - targetY) * animProgress;
                return { x, y, total, date: r.payment_date, tx: r.tx_count };
            });

            if (mode === "bar") {
                const barW = Math.min(72, Math.max(24, (plotW / rows.length) * 0.48));
                points.forEach((p) => {
                    const grad = ctx.createLinearGradient(0, p.y, 0, pad.top + plotH);
                    grad.addColorStop(0, "#00e5ff");
                    grad.addColorStop(0.55, "#3b82f6");
                    grad.addColorStop(1, "rgba(139, 92, 246, 0.35)");

                    const bh = pad.top + plotH - p.y;
                    const r = Math.min(10, barW / 2, bh / 2);
                    ctx.beginPath();
                    ctx.moveTo(p.x - barW / 2, pad.top + plotH);
                    ctx.lineTo(p.x - barW / 2, p.y + r);
                    ctx.quadraticCurveTo(p.x - barW / 2, p.y, p.x - barW / 2 + r, p.y);
                    ctx.lineTo(p.x + barW / 2 - r, p.y);
                    ctx.quadraticCurveTo(p.x + barW / 2, p.y, p.x + barW / 2, p.y + r);
                    ctx.lineTo(p.x + barW / 2, pad.top + plotH);
                    ctx.closePath();
                    ctx.fillStyle = grad;
                    ctx.shadowColor = "rgba(0, 229, 255, 0.35)";
                    ctx.shadowBlur = 16;
                    ctx.fill();
                    ctx.shadowBlur = 0;
                });
            } else {
                // Smooth Area Line
                const areaGrad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
                areaGrad.addColorStop(0, "rgba(0, 229, 255, 0.38)");
                areaGrad.addColorStop(1, "rgba(59, 130, 246, 0.02)");

                ctx.beginPath();
                ctx.moveTo(points[0].x, pad.top + plotH);
                points.forEach((p) => ctx.lineTo(p.x, p.y));
                ctx.lineTo(points[points.length - 1].x, pad.top + plotH);
                ctx.closePath();
                ctx.fillStyle = areaGrad;
                ctx.fill();

                ctx.beginPath();
                points.forEach((p, idx) => (idx === 0 ? ctx.moveTo(p.x, p.y) : ctx.lineTo(p.x, p.y)));
                ctx.strokeStyle = "#00e5ff";
                ctx.lineWidth = 3;
                ctx.shadowColor = "rgba(0, 229, 255, 0.45)";
                ctx.shadowBlur = 12;
                ctx.stroke();
                ctx.shadowBlur = 0;
            }

            // Data dots & X labels
            ctx.textAlign = "center";
            ctx.textBaseline = "top";
            points.forEach((p) => {
                ctx.beginPath();
                ctx.arc(p.x, p.y, 5, 0, Math.PI * 2);
                ctx.fillStyle = "#fff";
                ctx.fill();
                ctx.strokeStyle = "#00e5ff";
                ctx.lineWidth = 2.5;
                ctx.stroke();

                ctx.fillStyle = textColor;
                ctx.font = "600 12px sans-serif";
                ctx.fillText(p.date, p.x, pad.top + plotH + 14);
            });
        };

        const animateChart = () => {
            const start = performance.now();
            const step = (now) => {
                const p = Math.min((now - start) / 700, 1);
                const eased = 1 - Math.pow(1 - p, 3);
                drawChart(eased);
                if (p < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        };

        window.__drivexRedrawChart = () => drawChart(1);
        window.addEventListener("resize", () => drawChart(1), { passive: true });
        animateChart();

        chartCanvas.addEventListener("mousemove", (e) => {
            if (!points.length || !chartTooltip) return;
            const rect = chartCanvas.getBoundingClientRect();
            const mx = e.clientX - rect.left;
            let closest = null;
            let bestDist = 48;
            points.forEach((p) => {
                const d = Math.abs(mx - p.x);
                if (d < bestDist) {
                    bestDist = d;
                    closest = p;
                }
            });
            if (closest) {
                chartTooltip.innerHTML = `<span>${closest.date}</span><strong>${formatMoney(closest.total)}</strong><span>${closest.tx} payment${Number(closest.tx) === 1 ? "" : "s"}</span>`;
                chartTooltip.style.left = `${closest.x}px`;
                chartTooltip.style.top = `${closest.y}px`;
                chartTooltip.classList.remove("hidden");
            } else {
                chartTooltip.classList.add("hidden");
            }
        });

        chartCanvas.addEventListener("mouseleave", () => {
            chartTooltip?.classList.add("hidden");
        });

        document.querySelectorAll("[data-chart-mode]").forEach((btn) => {
            btn.addEventListener("click", () => {
                document.querySelectorAll("[data-chart-mode]").forEach((b) => b.classList.remove("active"));
                btn.classList.add("active");
                mode = btn.dataset.chartMode || "bar";
                animateChart();
            });
        });
    }
})();
