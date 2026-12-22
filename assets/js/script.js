document.addEventListener("DOMContentLoaded", function () {
    // 1. Mobile Navigation Toggle
    const mobileMenuBtn = document.getElementById("mobileMenuBtn");
    const navCollapse = document.getElementById("navCollapse");

    if (mobileMenuBtn && navCollapse) {
        mobileMenuBtn.addEventListener("click", function () {
            navCollapse.classList.toggle("open");
            mobileMenuBtn.textContent = navCollapse.classList.contains("open") ? "✕" : "☰";
        });
    }

    // 2. Search Form Validation (Prevent same origin & destination)
    const searchForm = document.querySelector(".search-form");
    if (searchForm) {
        searchForm.addEventListener("submit", function (e) {
            const origin = document.getElementById("origin") ? document.getElementById("origin").value : "";
            const destination = document.getElementById("destination") ? document.getElementById("destination").value : "";

            if (origin && destination && origin !== "0" && origin === destination) {
                e.preventDefault();
                alert("Departure and arrival stations cannot be the same. Please select a different destination.");
            }
        });
    }

    // 3. Auto Red Asterisk (*) on ALL Required Fields across all pages
    const requiredFields = document.querySelectorAll("input[required], select[required], textarea[required]");
    requiredFields.forEach(function (field) {
        let label = null;

        // Find matching label via 'for' attribute or inside the same .form-group
        if (field.id) {
            label = document.querySelector(`label[for="${field.id}"]`);
        }
        if (!label) {
            const formGroup = field.closest(".form-group");
            if (formGroup) {
                label = formGroup.querySelector("label");
            }
        }

        // Append red asterisk only if not already present
        if (label && !label.querySelector(".req") && !label.textContent.includes("*")) {
            const star = document.createElement("span");
            star.className = "req";
            star.textContent = " *";
            label.appendChild(star);
        }
    });

    // 4. Auto Show/Hide Password Eye Button on ALL Password Fields
    const passwordInputs = document.querySelectorAll('input[type="password"]');
    passwordInputs.forEach(function (input) {
        if (input.parentElement.classList.contains("password-wrapper")) return;

        const wrapper = document.createElement("div");
        wrapper.className = "password-wrapper";
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const toggleBtn = document.createElement("button");
        toggleBtn.type = "button";
        toggleBtn.className = "toggle-pw-btn";
        toggleBtn.setAttribute("aria-label", "Show or hide password");
        toggleBtn.title = "Show password";
        toggleBtn.textContent = "👁️";

        toggleBtn.addEventListener("click", function () {
            const isHidden = input.type === "password";
            input.type = isHidden ? "text" : "password";
            toggleBtn.textContent = isHidden ? "🙈" : "👁️";
            toggleBtn.title = isHidden ? "Hide password" : "Show password";
        });

        wrapper.appendChild(toggleBtn);
    });
});