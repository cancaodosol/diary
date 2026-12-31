(function () {
    const container = document.getElementById("review-container");
    const btnPrev = document.querySelector(".js-load-prev");
    const btnNext = document.querySelector(".js-load-next");
    const btnMore = document.querySelector(".js-load-more");
    const buttons = [btnPrev, btnNext, btnMore];

    const collapseIfLong = (text) => {
        text.classList.add("is-collapsed");
        if(text.scrollHeight <= text.clientHeight) {
            text.classList.remove("is-collapsed");
            return;
        }

        const button = document.createElement("button");
        button.type = "button";
        button.className = "review-more";
        button.textContent = "続きを読む";
        button.addEventListener("click", () => {
            const opened = text.classList.toggle("is-open");
            text.classList.toggle("is-collapsed", !opened);
            button.textContent = opened ? "閉じる" : "続きを読む";
            if(!opened) text.scrollIntoView({ block: "nearest" });
        });
        text.after(button);
    };

    // 画像を隠すと残る空行に印を付け、画像と一緒に隠せるようにする
    const markImageBreaks = (img) => {
        let node = img.nextSibling;
        while(node && (node.nodeName === "BR" || (node.nodeType === Node.TEXT_NODE && !node.textContent.trim()))) {
            if(node.nodeName === "BR") node.classList.add("review-image-break");
            node = node.nextSibling;
        }
    };

    // 本文中の画像を、本文の下に正方形で並べる。押すとその下に大きく表示する
    const createImageList = (images) => {
        const list = document.createElement("div");
        list.className = "review-images";
        images.forEach((image, index) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "review-image";
            button.setAttribute("aria-label", `画像${index + 1}を拡大`);
            button.setAttribute("aria-expanded", "false");

            const thumbnail = document.createElement("img");
            thumbnail.loading = "lazy";
            thumbnail.alt = "";
            thumbnail.src = image.src;
            button.appendChild(thumbnail);

            button.addEventListener("click", () => {
                const opened = button.getAttribute("aria-expanded") === "true";
                list.querySelectorAll(".review-image").forEach((other) => other.setAttribute("aria-expanded", "false"));
                if(list.nextElementSibling?.classList.contains("review-image-large")) list.nextElementSibling.remove();
                if(opened) return;

                button.setAttribute("aria-expanded", "true");
                const large = document.createElement("img");
                large.className = "review-image-large";
                large.alt = "";
                large.src = image.src;
                list.after(large);
            });
            list.appendChild(button);
        });
        return list;
    };

    const setup = (root) => {
        if(window.Prism) Prism.highlightAllUnder(root);
        root.querySelectorAll(".js-review-text").forEach((text) => {
            const images = Array.from(text.querySelectorAll("img"));
            images.forEach(markImageBreaks);
            if(images.length > 0) text.after(createImageList(images));

            const hasOtherContent = text.textContent.trim() || text.querySelector("iframe, video, audio");
            if(images.length > 0 && !hasOtherContent) {
                text.classList.add("is-image-only");
                return;
            }
            collapseIfLong(text);
        });
    };

    // 次に読み込むURL。最初に押したボタンの方向で決まり、以降は同じ方向に進む
    let nextLoadUrl = null;

    const load = async (url) => {
        buttons.forEach((button) => button.disabled = true);
        try {
            const res = await fetch(url, { headers: { "Accept": "application/json" } });
            if(!res.ok) throw new Error(`${res.status} ${res.statusText}`);
            const data = await res.json();

            const box = document.createElement("div");
            container.appendChild(box);
            box.appendChild(document.createRange().createContextualFragment(data.html));
            setup(box);

            nextLoadUrl = data.nextUrl;
            btnPrev.classList.add("d-none");
            btnNext.classList.add("d-none");
            btnMore.classList.remove("d-none");
        } catch (err) {
            console.error("読み込みエラー", err);
            alert("読み込みに失敗しました: " + err.message);
        } finally {
            buttons.forEach((button) => button.disabled = false);
        }
    };

    btnPrev.addEventListener("click", () => load(container.dataset.prevUrl));
    btnNext.addEventListener("click", () => load(container.dataset.nextUrl));
    btnMore.addEventListener("click", () => load(nextLoadUrl));

    setup(container);
})();
