(function() {
    const config = window.xmlCleanerAdminConfig || {};
    const ajaxUrl = typeof config.ajaxUrl === "string" ? config.ajaxUrl : "";
    const batchSize = Number.isFinite(parseInt(config.batchSize, 10)) ? Math.max(1, Math.min(50, parseInt(config.batchSize, 10))) : 50;
    const messages = config.messages || {};

    const form = document.getElementById("xml-cleaner-form");
    const input = document.getElementById("xml-cleaner-input");
    const choose = document.getElementById("xml-cleaner-choose");
    const dropzone = document.getElementById("xml-cleaner-dropzone");
    const progress = document.getElementById("xml-cleaner-progress");
    const progressFill = document.getElementById("xml-cleaner-progress-fill");
    const progressLabel = document.getElementById("xml-cleaner-progress-label");
    const progressStats = document.getElementById("xml-cleaner-progress-stats");
    const fileName = document.getElementById("xml-cleaner-filename");
    const status = document.getElementById("xml-cleaner-status");
    const submit = document.getElementById("xml-cleaner-submit");
    const logs = document.getElementById("xml-cleaner-logs");
    const nonceInput = form ? form.querySelector("input[name='upload_xml_nonce']") : null;

    if (!form || !input || !choose || !dropzone || !progress || !progressFill || !progressLabel || !progressStats || !status || !submit || !logs || !nonceInput || !ajaxUrl) {
        return;
    }

    const msgUploading = typeof messages.uploading === "string" ? messages.uploading : "Téléversement du fichier XML...";
    const msgFailed = typeof messages.failed === "string" ? messages.failed : "L'import a échoué.";
    const msgStartedTemplate = typeof messages.started === "string" ? messages.started : "Import démarré : %d annonce(s) à traiter (type %s).";
    const msgPreparing = typeof messages.preparing === "string" ? messages.preparing : "Préparation de l’import...";

    let importJob = null;
    let displayedProcessed = 0;
    let targetProcessed = 0;
    let animationTimer = null;

    const toInt = (value) => {
        const parsed = parseInt(value, 10);
        return Number.isFinite(parsed) ? parsed : 0;
    };

    const setFileLabel = () => {
        fileName.textContent = input.files && input.files[0] ? input.files[0].name : "";
    };

    const setStatusError = (message) => {
        status.innerHTML = "";
        const wrapper = document.createElement("div");
        wrapper.className = "notice notice-error inline";
        const p = document.createElement("p");
        p.textContent = message;
        wrapper.appendChild(p);
        status.appendChild(wrapper);
    };

    const appendLog = (message, type) => {
        if (!message) {
            return;
        }

        const line = document.createElement("p");
        line.className = "xml-cleaner-log is-" + (type || "info");
        line.textContent = "[" + new Date().toLocaleTimeString() + "] " + message;
        logs.appendChild(line);

        while (logs.children.length > 300) {
            logs.removeChild(logs.firstChild);
        }

        logs.scrollTop = logs.scrollHeight;
    };

    const appendLogs = (entries) => {
        if (!Array.isArray(entries)) {
            return;
        }

        entries.forEach((entry) => {
            if (!entry) {
                return;
            }

            if (typeof entry === "string") {
                appendLog(entry, "info");
                return;
            }

            if (typeof entry.message === "string") {
                appendLog(entry.message, entry.type || "info");
            }
        });
    };

    const processedCount = (data) => toInt(data.imported) + toInt(data.skipped) + toInt(data.failed);

    const setProgress = (processed, total, imported, skipped, failed) => {
        const safeTotal = Math.max(0, toInt(total));
        const safeProcessed = Math.max(0, toInt(processed));
        const percent = safeTotal > 0 ? Math.min(100, Math.round((safeProcessed / safeTotal) * 100)) : 0;

        progressFill.style.width = percent + "%";
        progressLabel.textContent = percent + "%";

        if (safeTotal === 0) {
            progressStats.textContent = msgPreparing;
            return;
        }

        progressStats.textContent = safeProcessed + " / " + safeTotal + " traitée(s) — "
            + toInt(imported) + " insérée(s), "
            + toInt(skipped) + " ignorée(s), "
            + toInt(failed) + " erreur(s)";
    };

    const animateProgress = () => {
        if (animationTimer !== null) {
            return;
        }

        animationTimer = window.setInterval(function() {
            if (!importJob) {
                window.clearInterval(animationTimer);
                animationTimer = null;
                return;
            }

            if (displayedProcessed >= targetProcessed) {
                window.clearInterval(animationTimer);
                animationTimer = null;
                return;
            }

            displayedProcessed += 1;
            setProgress(displayedProcessed, importJob.total, importJob.imported, importJob.skipped, importJob.failed);
        }, 16);
    };

    const finishImport = (response) => {
        importJob = {
            total: toInt(response.total),
            imported: toInt(response.imported),
            skipped: toInt(response.skipped),
            failed: toInt(response.failed)
        };

        displayedProcessed = processedCount(response);
        targetProcessed = displayedProcessed;
        setProgress(displayedProcessed, importJob.total, importJob.imported, importJob.skipped, importJob.failed);

        window.setTimeout(function() {
            window.location.href = response.redirect_url;
        }, 150);
    };

    const postFormData = (data, onSuccess, onFailure) => {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", ajaxUrl, true);
        xhr.responseType = "json";

        xhr.addEventListener("load", function() {
            if (xhr.status < 200 || xhr.status >= 300 || !xhr.response) {
                onFailure(msgFailed);
                return;
            }

            if (!xhr.response.success) {
                const message = xhr.response.data && xhr.response.data.message ? xhr.response.data.message : msgFailed;
                onFailure(message);
                return;
            }

            onSuccess(xhr.response.data);
        });

        xhr.addEventListener("error", function() {
            onFailure(msgFailed);
        });

        xhr.send(data);
    };

    const processNextBatch = () => {
        const data = new FormData();
        data.append("action", "xml_cleaner_process_import");
        data.append("upload_xml_nonce", nonceInput.value);
        data.append("job_id", importJob.job_id);
        data.append("batch_size", String(batchSize));

        postFormData(
            data,
            function(responseData) {
                importJob.imported = toInt(responseData.imported);
                importJob.skipped = toInt(responseData.skipped);
                importJob.failed = toInt(responseData.failed);
                importJob.total = toInt(responseData.total);

                appendLogs(responseData.logs);
                targetProcessed = processedCount(responseData);
                animateProgress();

                if (responseData.done) {
                    finishImport(responseData);
                    return;
                }

                processNextBatch();
            },
            function(message) {
                submit.disabled = false;
                appendLog(message, "error");
                setStatusError(message);
            }
        );
    };

    choose.addEventListener("click", function() {
        input.click();
    });

    input.addEventListener("change", setFileLabel);

    ["dragenter", "dragover"].forEach(function(eventName) {
        dropzone.addEventListener(eventName, function(event) {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.add("is-dragover");
        });
    });

    ["dragleave", "drop"].forEach(function(eventName) {
        dropzone.addEventListener(eventName, function(event) {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.remove("is-dragover");
        });
    });

    dropzone.addEventListener("drop", function(event) {
        if (event.dataTransfer.files && event.dataTransfer.files.length) {
            input.files = event.dataTransfer.files;
            setFileLabel();
        }
    });

    form.addEventListener("submit", function(event) {
        if (!input.files || !input.files[0]) {
            return;
        }

        event.preventDefault();

        const data = new FormData();
        data.append("action", "xml_cleaner_upload");
        data.append("upload_xml_nonce", nonceInput.value);
        data.append("xml_file", input.files[0]);

        progress.style.display = "block";
        submit.disabled = true;
        status.innerHTML = "";
        logs.innerHTML = "";
        importJob = null;
        displayedProcessed = 0;
        targetProcessed = 0;
        
        if (animationTimer !== null) {
            window.clearInterval(animationTimer);
            animationTimer = null;
        }

        setProgress(0, 0, 0, 0, 0);
        appendLog(msgUploading, "info");

        postFormData(
            data,
            function(responseData) {
                importJob = {
                    job_id: responseData.job_id,
                    total: toInt(responseData.total),
                    imported: 0,
                    skipped: 0,
                    failed: 0,
                    post_type: typeof responseData.post_type === "string" ? responseData.post_type : "post"
                };

                setProgress(0, importJob.total, 0, 0, 0);
                appendLog(
                    msgStartedTemplate
                        .replace("%d", String(importJob.total))
                        .replace("%s", importJob.post_type),
                    "info"
                );
                processNextBatch();
            },
            function(message) {
                submit.disabled = false;
                appendLog(message, "error");
                setStatusError(message);
            }
        );
    });
})();
