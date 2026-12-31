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

    // 各期間の中の日付の並び。サーバーからは古い順（asc）で届く。選んだ順番はブラウザに保存する
    const ORDER_KEY = "reviewDateOrder";
    const orderButtons = document.querySelectorAll(".js-order");
    let order = localStorage.getItem(ORDER_KEY) === "desc" ? "desc" : "asc";

    const reverseNodes = (nodes) => {
        if(nodes.length === 0) return;
        const parent = nodes[0].parentNode;
        const end = nodes[nodes.length - 1].nextSibling;
        Array.from(nodes).reverse().forEach((node) => parent.insertBefore(node, end));
    };

    const applyOrder = () => {
        container.querySelectorAll(".review-period").forEach((period) => {
            if((period.dataset.order ?? "asc") === order) return;
            [".review-overview-date", ".review-overview-day", ".review-day"]
                .forEach((selector) => reverseNodes(period.querySelectorAll(selector)));
            period.dataset.order = order;
        });
        orderButtons.forEach((button) => {
            const selected = button.dataset.order === order;
            button.classList.toggle("active", selected);
            button.setAttribute("aria-pressed", selected);
        });
    };

    orderButtons.forEach((button) => button.addEventListener("click", () => {
        order = button.dataset.order;
        localStorage.setItem(ORDER_KEY, order);
        applyOrder();
    }));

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
            applyOrder();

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
    applyOrder();

    // 俯瞰図が横スクロールになる画面幅では、指定日の列が見える位置まで動かす
    const selectedDate = container.querySelector(".review-overview-date.is-selected");
    if(selectedDate) {
        const overview = selectedDate.closest(".review-overview");
        overview.scrollLeft = selectedDate.offsetLeft - (overview.clientWidth - selectedDate.offsetWidth) / 2;
    }
})();
