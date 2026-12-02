import { getIconSvgByType } from "./mod_icons.js";

const canvas = document.querySelector(".canvas");
const milestoneInfo = document.querySelector(".info");
const infoCloseBtnDiv = milestoneInfo.querySelector(".closeBtn");
const itemModal = document.getElementById("item-editor-modal");
const itemForm = document.getElementById("item-editor-form");
const stageModal = document.getElementById("stage-editor-modal");
const stageForm = document.getElementById("stage-editor-form");
const recipeModal = document.getElementById("recipe-editor-modal");
const recipeForm = document.getElementById("recipe-editor-form");
const graphModal = document.getElementById("graph-editor-modal");
const graphForm = document.getElementById("graph-editor-form");
const bannedRecipesContainer = document.getElementById(
    "banned-recipes-container",
);
const addBannedRecipeBtn = document.getElementById("add-banned-recipe-btn");

const INITIAL_OFFSET_X = -1000;
const INITIAL_OFFSET_Y = -500;

// Destructure AppData passed from Blade view
const { graphs, milestones, milestone_closure, isAdmin, csrfToken, baseUrl } =
    window.AppData;

/**
 * Translates a key from window.AppData.i18n (rendered from lang/{locale}/stages.php `js`).
 * @param {string} key
 * @param {object} [replace] Values for `:name` placeholders.
 * @returns {string}
 */
function notifyError(message) {
    window.arfToast({ type: "error", message: String(message) });
}

function notifySuccess(message) {
    window.arfToast({ type: "success", message: String(message) });
}

function t(key, replace = {}) {
    const dict = window.AppData.i18n || {};
    let line = typeof dict[ key ] === "string" ? dict[ key ] : key;
    for (const [ name, value ] of Object.entries(replace)) {
        line = line.split(`:${name}`).join(String(value));
    }
    return line;
}

// Constants for grid calculations
const GRID_CELL_SPACING = 80;
const NODE_CONTENT_DIAMETER = 70;
const NODE_BORDER_WIDTH = 5;
const NODE_ACTUAL_DIAMETER = NODE_CONTENT_DIAMETER + 2 * NODE_BORDER_WIDTH;

// --- START: Global state variables ---
/**
 * The current interaction mode for admins.
 * Can be 'view', 'add', 'delete', 'link', 'unlink'.
 * @type {string}
 */
let currentMode = "view";

/**
 * Stores the ID of the first node selected during a link/unlink operation.
 * @type {string|null}
 */
let selectedSourceNode = null;

/**
 * Stores the ID of the currently displayed milestone in the info panel.
 * @type {string|null}
 */
var currentNodeId = null;

/**
 * Stores the data of the milestone currently displayed in the info panel. Used for editing.
 * @type {object|null}
 */
window.currentMilestoneData = null;

/**
 * Flag to indicate if the info panel is in edit mode.
 * @type {boolean}
 */
let isEditing = false;

/**
 * Stores the Sanctum API token to avoid repeated requests.
 * @type {string|null}
 */
let apiToken = null;

/**
 * Editor move vars
 */
let isDraggingNode = false;
let draggedNode = null;
let dragOffsetX = 0;
let dragOffsetY = 0;
// --- END: Global state variables ---

let currentGraphId = null;

/**
 * Sets up all event listeners for the page.
 */
function setupEventListeners() {
    let dragging = false;
    let startX, startY;
    let initialLeft, initialTop;

    const bgElement = document.querySelector(".bg");

    bgElement.addEventListener("mousedown", (e) => {
        if (
            e.target.closest(".node") ||
            e.target.closest(".link-path") ||
            e.target.closest(".reset-view-btn") ||
            e.target.closest(".sidebar-tabs")
        )
            return;

        dragging = true;

        startX = e.clientX;
        startY = e.clientY;

        initialLeft = parseInt(canvas.style.left || 0);
        initialTop = parseInt(canvas.style.top || 0);

        canvas.style.cursor = "grabbing";
        bgElement.style.cursor = "grabbing";
    });

    document.addEventListener("mousemove", (e) => {
        if (dragging) {
            const deltaX = e.clientX - startX;
            const deltaY = e.clientY - startY;

            const newLeft = initialLeft + deltaX;
            const newTop = initialTop + deltaY;

            canvas.style.left = `${newLeft}px`;
            canvas.style.top = `${newTop}px`;

            bgElement.style.backgroundPosition = `${newLeft}px ${newTop}px`;
        }
    });

    document.addEventListener("mouseup", () => {
        if (dragging) {
            dragging = false;
            canvas.style.cursor = "";
            bgElement.style.cursor = "";
        }
    });

    // Move mode event listerners
    document.addEventListener("mousedown", startDragNode);
    document.addEventListener("mousemove", dragNode);
    document.addEventListener("mouseup", endDragNode);

    // Main click handler for the canvas
    canvas.addEventListener("click", handleCanvasClick);

    // Info panel close button
    infoCloseBtnDiv.addEventListener("click", hideMilestoneInfo);

    window.addEventListener("resize", resizeCanvasToFitViewport);

    // Setup admin-specific listeners
    if (isAdmin) {
        setupAdminEventListeners();
    }

    itemModal
        .querySelector(".modal-close-btn")
        .addEventListener("click", closeItemModal);
    itemModal
        .querySelector(".cancel-btn")
        .addEventListener("click", closeItemModal);

    stageModal
        .querySelector(".modal-close-btn")
        .addEventListener("click", closeStageModal);
    stageModal
        .querySelector(".cancel-btn")
        .addEventListener("click", closeStageModal);
    stageForm.addEventListener("submit", handleStageFormSubmit);

    recipeModal
        .querySelector(".modal-close-btn")
        .addEventListener("click", closeRecipeModal);
    recipeModal
        .querySelector(".cancel-btn")
        .addEventListener("click", closeRecipeModal);
    document
        .getElementById("add-ingredient-btn")
        .addEventListener("click", addIngredientField);
    document
        .getElementById("add-result-btn")
        .addEventListener("click", addResultField);
    recipeForm.addEventListener("submit", handleRecipeFormSubmit);

    // Graph modal
    if (graphModal) {
        graphModal.querySelector(".modal-close-btn").addEventListener("click", closeGraphModal);
        graphModal.querySelector(".cancel-btn").addEventListener("click", closeGraphModal);
        graphForm.addEventListener("submit", handleGraphFormSubmit);
    }

    addBannedRecipeBtn.addEventListener("click", () =>
        createBannedRecipeInput(),
    );

    itemForm.addEventListener("submit", async (e) => {
        e.preventDefault();

        const type = document.getElementById("modal-item-type").value;
        const itemId = document.getElementById("modal-item-id").value;
        const milestoneId = milestoneInfo.dataset.milestoneId;

        let url, method;
        let body = {
            item_id: document.getElementById("modal-item-id-input").value,
            display_name: document.getElementById("modal-display-name").value,
            image_path: document.getElementById("modal-image-path").value,
        };

        if (type === "unlocks") {
            const recipesToBan = Array.from(
                document.querySelectorAll(".banned-recipe-value"),
            )
                .map((input) => input.value.trim())
                .filter((value) => value !== "");
            body.recipes_to_ban = recipesToBan;

            body.shop_price =
                parseInt(document.getElementById("modal-shop-price").value) ||
                null;
            url = itemId
                ? `${baseUrl}/api/unlocks/${itemId}`
                : `${baseUrl}/api/milestones/${milestoneId}/unlocks`;
        } else {
            body.amount = parseInt(
                document.getElementById("modal-amount").value,
            );
            url = itemId
                ? `${baseUrl}/api/requirements/${itemId}`
                : `${baseUrl}/api/milestones/${milestoneId}/requirements`;
        }

        method = itemId ? "PUT" : "POST";

        try {
            const token = await getApiToken();
            const response = await fetch(url, {
                method,
                headers: createApiHeaders(token),
                body: JSON.stringify(body),
            });
            if (!response.ok)
                throw new Error(`API error: ${response.statusText}`);

            showMilestonesInfo(milestones.find((m) => m.id == milestoneId));
            closeItemModal();
        } catch (error) {
            console.error("Failed to save item:", error);
            notifyError(t("error", { message: error.message }));
        }
    });

    milestoneInfo.addEventListener("click", async (e) => {
        if (e.target.matches(".item-action-btn.edit")) {
            const itemId = parseInt(e.target.dataset.itemId, 10);
            const itemType = e.target.dataset.itemType;
            openItemModal(itemType, itemId);
        }
        if (e.target.matches(".item-action-btn.delete")) {
            if (!confirm(t("confirm_delete_item"))) return;

            const itemId = e.target.dataset.itemId;
            const itemType = e.target.dataset.itemType;
            const url = `${baseUrl}/api/${itemType}/${itemId}`;

            try {
                const token = await getApiToken();
                const response = await fetch(url, {
                    method: "DELETE",
                    headers: createApiHeaders(token),
                });
                if (!response.ok) throw new Error("Failed to delete item");

                showMilestonesInfo(
                    milestones.find(
                        (m) => m.id == milestoneInfo.dataset.milestoneId,
                    ),
                );
            } catch (error) {
                console.error(error);
                notifyError(t("delete_item_failed"));
            }
        }

        if (e.target.closest(".recipe-edit-btn")) {
            const unlockId =
                e.target.closest(".recipe-edit-btn").dataset.unlockId;
            openRecipeModal(unlockId);
        }
    });

    const resetBtn = document.getElementById("resetViewBtn");
    if (resetBtn) {
        resetBtn.addEventListener("click", resetView);
    }
}

/**
 * Sets up event listeners for admin controls.
 */
function setupAdminEventListeners() {
    const exportBtn = document.getElementById("exportStagesBtn");
    const importBtn = document.getElementById("importStagesBtn");
    const importFileInput = document.getElementById("importFileInput");

    if (exportBtn) {
        exportBtn.addEventListener("click", handleExport);
    }

    if (importBtn && importFileInput) {
        importBtn.addEventListener("click", () => importFileInput.click());
        importFileInput.addEventListener("change", handleFileImport);
    }

    // Graph Controls
    document.getElementById("addGraphBtn").addEventListener("click", () => {
        graphForm.reset();
        document.getElementById("graph-modal-id").value = "";
        document.getElementById("graph-modal-title").textContent = t("add_graph");
        graphModal.classList.remove("modal-hidden");
    });

    document.getElementById("editGraphBtn").addEventListener("click", () => {
        if (!currentGraphId) return notifyError(t("select_graph_first"));
        const graph = window.AppData.graphs.find(g => g.id === currentGraphId);
        if (!graph) return;

        document.getElementById("graph-modal-id").value = graph.id;
        document.getElementById("graph-modal-name").value = graph.name;
        document.getElementById("graph-modal-icon").value = graph.icon_item_id;
        document.getElementById("graph-modal-categories").value = graph.categories ? graph.categories.join(', ') : '';
        document.getElementById("graph-modal-title").textContent = t("edit_graph");
        graphModal.classList.remove("modal-hidden");
    });

    document.getElementById("deleteGraphBtn").addEventListener("click", async () => {
        if (!currentGraphId) return notifyError(t("select_graph_first"));
        if (!confirm(t("confirm_delete_graph"))) return;

        const token = await getApiToken();
        if (!token) return;

        try {
            const response = await fetch(`${baseUrl}/api/graphs/${currentGraphId}`, {
                method: "DELETE",
                headers: createApiHeaders(token)
            });

            if (!response.ok) {
                const data = await response.json();
                throw new Error(data.message || t("delete_graph_failed"));
            }

            const index = window.AppData.graphs.findIndex(g => g.id === currentGraphId);
            if (index > -1) window.AppData.graphs.splice(index, 1);

            notifySuccess(t("graph_deleted"));
            currentGraphId = null;
            localStorage.removeItem('lastGraphId');
            initSidebar();
        } catch (error) {
            notifyError(error.message);
        }
    });

    // Stage Controls
    document
        .getElementById("addStageBtn")
        .addEventListener("click", handleAddStage);
    document
        .getElementById("deleteStageBtn")
        .addEventListener("click", handleDeleteStage);

    // Edit/Save/Cancel buttons in the info panel
    document
        .getElementById("editBtn")
        .addEventListener("click", startEditing);
    document
        .getElementById("cancelBtn")
        .addEventListener("click", () => setEditMode(false));
    document.getElementById("saveBtn").addEventListener("click", handleSave);

    // Mode-switching buttons
    const adminModeButtons = document.querySelectorAll(
        ".admin-controls .admin-mode-btn",
    );
    adminModeButtons.forEach((button) => {
        button.addEventListener("click", () => {
            adminModeButtons.forEach((btn) => btn.classList.remove("active"));
            button.classList.add("active");
            currentMode = button.dataset.mode;
            resetSelection();
            updateCanvasCursor();
        });
    });
}

/**
 * Main click handler, delegates actions based on the current mode.
 * @param {MouseEvent} event
 */
function handleCanvasClick(event) {
    const clickedNodeEl = event.target.closest(".node");
    const clickedPathEl = event.target.closest(".link-path");

    if (isAdmin) {
        // Admin interactions
        // START: Prioritize link clicks in unlink mode
        if (currentMode === "unlink" && clickedPathEl) {
            handleDeleteLinkByClick(clickedPathEl);
            return; // Stop processing to prevent other actions
        }
        // END: Prioritize link clicks

        switch (currentMode) {
            case "add":
                if (!clickedNodeEl) handleAddNode(event);
                return;
            case "delete":
                if (clickedNodeEl) handleDeleteNode(clickedNodeEl.id);
                return;
            case "link": // Unlink is now handled by direct click, so this only does linking
                if (clickedNodeEl) handleLinkNode(clickedNodeEl);
                return;
        }
    }

    // Default 'view' mode interaction for everyone
    if (clickedNodeEl) {
        if (clickedNodeEl.id !== currentNodeId) {
            showMilestonesInfo(
                milestones.find((m) => m.id == clickedNodeEl.id),
            );
            currentNodeId = clickedNodeEl.id;
        }
    } else if (!clickedPathEl) {
        // Hide info panel only if clicking the background
        hideMilestoneInfo();
        resetSelection();
        currentNodeId = null;
    }
}

// --- START: Admin Action Functions ---

/**
 * Handles deleting a link by directly clicking on its SVG path.
 * @param {SVGPathElement} pathElement The clicked SVG path element.
 */
async function handleDeleteLinkByClick(pathElement) {
    const sourceId = pathElement.dataset.sourceId;
    const targetId = pathElement.dataset.targetId;

    if (!sourceId || !targetId) {
        console.error(
            "Link is missing source/target ID attributes.",
            pathElement,
        );
        return;
    }

    if (
        !confirm(
            t("confirm_delete_link", { source: sourceId, target: targetId }),
        )
    ) {
        return;
    }

    const token = await getApiToken();
    if (!token) return;

    try {
        const response = await fetch(`${baseUrl}/api/milestone-closures`, {
            method: "DELETE",
            headers: createApiHeaders(token),
            body: JSON.stringify({ source_id: sourceId, target_id: targetId }),
        });

        if (!response.ok) {
            throw new Error(
                t("delete_link_failed", { status: response.status }),
            );
        }

        // On success, update UI and local data
        pathElement.parentElement.remove(); // Remove the entire <svg> container
        const linkIndex = milestone_closure.findIndex(
            (c) => c.milestone_id == sourceId && c.descendant_id == targetId,
        );
        if (linkIndex > -1) {
            milestone_closure.splice(linkIndex, 1);
        }

        console.log("Link deleted successfully!");
    } catch (error) {
        console.error("Delete Link Error:", error);
        notifyError(t("error", { message: error.message }));
    }
}

/**
 * Handles the process of adding a new node on the canvas.
 * @param {MouseEvent} event
 */
async function handleAddNode(event) {
    if (!currentGraphId) {
        notifyError(t("select_graph_before_milestone"));
        return;
    }

    const name = prompt(t("prompt_node_name"), t("default_node_name"));
    if (!name) return;
    const stageId = prompt(t("prompt_stage_id"), "1");
    if (!stageId || isNaN(parseInt(stageId))) {
        notifyError(t("invalid_stage_id"));
        return;
    }

    const canvasRect = canvas.getBoundingClientRect();
    const clickX = event.clientX - canvasRect.left;
    const clickY = event.clientY - canvasRect.top;

    const gridX = Math.round(clickX / GRID_CELL_SPACING);
    const gridY = Math.round(clickY / GRID_CELL_SPACING);

    const newNodeData = {
        name,
        description: t("default_node_description"),
        stage_id: parseInt(stageId),
        graph_id: currentGraphId,
        icon_type: "default",
        x: gridX,
        y: gridY,
        reward_progress_points: 10,
    };

    const token = await getApiToken();
    if (!token) return;

    try {
        const response = await fetch(`${baseUrl}/api/milestones`, {
            method: "POST",
            headers: createApiHeaders(token),
            body: JSON.stringify(newNodeData),
        });

        if (!response.ok) {
            if (response.status === 422) {
                const errorData = await response.json();
                const firstErrorKey = Object.keys(errorData.errors)[ 0 ];
                throw new Error(errorData.errors[ firstErrorKey ][ 0 ]);
            }
            throw new Error(`Server responded with ${response.status}`);
        }

        const createdNode = await response.json();

        milestones.push(createdNode);
        canvas.appendChild(createNode(createdNode));
        console.log("Node created successfully!");
    } catch (error) {
        console.error("Add Node Error:", error);
        notifyError(t("create_node_failed", { message: error.message }));
    }
}

/**
 * Handles deleting a node after confirmation.
 * @param {string} nodeId
 */
async function handleDeleteNode(nodeId) {
    if (
        !confirm(
            t("confirm_delete_node", { id: nodeId }),
        )
    )
        return;

    const token = await getApiToken();
    if (!token) return;

    try {
        const response = await fetch(`${baseUrl}/api/milestones/${nodeId}`, {
            method: "DELETE",
            headers: createApiHeaders(token),
        });
        if (!response.ok)
            throw new Error(`Server responded with ${response.status}`);

        document.getElementById(nodeId)?.remove();
        const index = milestones.findIndex((m) => m.id == nodeId);
        if (index > -1) milestones.splice(index, 1);

        window.AppData.milestone_closure = milestone_closure.filter(
            (link) =>
                link.milestone_id != nodeId && link.descendant_id != nodeId,
        );
        redrawAllLinks();
        console.log("Node deleted successfully!");
    } catch (error) {
        console.error("Delete Node Error:", error);
        notifyError(t("delete_node_failed", { message: error.message }));
    }
}

/**
 * Handles the two-click process for creating a link between nodes.
 * @param {HTMLElement} targetNodeEl
 */
async function handleLinkNode(targetNodeEl) {
    const targetId = targetNodeEl.id;

    if (!selectedSourceNode) {
        selectedSourceNode = targetId;
        targetNodeEl.classList.add("selected");
    } else {
        if (selectedSourceNode === targetId) {
            resetSelection();
            return;
        }

        const sourceId = selectedSourceNode;
        const token = await getApiToken();
        if (!token) {
            resetSelection();
            return;
        }

        try {
            const response = await fetch(`${baseUrl}/api/milestone-closures`, {
                method: "POST",
                headers: createApiHeaders(token),
                body: JSON.stringify({
                    source_id: sourceId,
                    target_id: targetId,
                }),
            });
            if (!response.ok) {
                if (response.status === 409)
                    throw new Error(t("link_exists"));
                throw new Error(
                    t("link_failed", { status: response.status }),
                );
            }

            const newLink = {
                milestone_id: Number(sourceId),
                descendant_id: Number(targetId),
            };
            milestone_closure.push(newLink);
            linkNodes(sourceId, targetId);
            console.log(`Linked ${sourceId} to ${targetId}`);
        } catch (error) {
            console.error(`Link Error:`, error);
            notifyError(t("error", { message: error.message }));
        } finally {
            resetSelection();
        }
    }
}

/**
 * Handles adding a new stage by opening the modal.
 */
function handleAddStage() {
    openStageModal();
}

/**
 * Handles deleting a stage by prompting for its NUMBER.
 */
async function handleDeleteStage() {
    const stageNumber = prompt(t("prompt_stage_number"));
    if (!stageNumber || isNaN(parseInt(stageNumber))) {
        notifyError(t("invalid_stage_number"));
        return;
    }

    // Find the stage in our AppData to get its ID for the API endpoint
    const stageToDelete = window.AppData.stages.find(
        (s) => s.number == stageNumber,
    );

    if (!stageToDelete) {
        notifyError(t("stage_not_found", { number: stageNumber }));
        return;
    }

    if (
        !confirm(
            t("confirm_delete_stage", { number: stageNumber, id: stageToDelete.id }),
        )
    ) {
        return;
    }

    const token = await getApiToken();
    if (!token) return;

    try {
        const response = await fetch(
            `${baseUrl}/api/stages/${stageToDelete.id}`,
            {
                method: "DELETE",
                headers: createApiHeaders(token),
            },
        );

        if (!response.ok) {
            const errorData = await response.json();
            throw new Error(
                errorData.message || t("server_status", { status: response.status }),
            );
        }

        const index = window.AppData.stages.findIndex(
            (s) => s.id == stageToDelete.id,
        );
        if (index > -1) {
            window.AppData.stages.splice(index, 1);
        }
        notifySuccess(t("stage_deleted", { number: stageNumber }));
    } catch (error) {
        console.error("Delete Stage Error:", error);
        notifyError(t("delete_stage_failed", { message: error.message }));
    }
}

/**
 * Opens the stage editor modal for creation.
 */
function openStageModal() {
    stageModal.classList.remove("modal-hidden");
    stageForm.reset();

    const nextNumber =
        Math.max(...window.AppData.stages.map((s) => s.number), 0) + 1;
    document.getElementById("stage-modal-title").textContent =
        t("create_stage_title", { number: nextNumber });
    document.getElementById("stage-modal-id").value = ""; // Clear ID for creation
}

/**
 * Closes the stage editor modal.
 */
function closeStageModal() {
    stageModal.classList.add("modal-hidden");
}

function closeGraphModal() {
    graphModal.classList.add("modal-hidden");
}

async function handleGraphFormSubmit(e) {
    e.preventDefault();
    const token = await getApiToken();
    if (!token) return;

    const id = document.getElementById("graph-modal-id").value;
    const rawCategories = document.getElementById("graph-modal-categories").value;
    const categories = rawCategories.split(',').map(c => c.trim()).filter(c => c !== "");

    const payload = {
        name: document.getElementById("graph-modal-name").value,
        icon_item_id: document.getElementById("graph-modal-icon").value,
        categories: categories.length > 0 ? categories : null
    };

    const method = id ? "PUT" : "POST";
    const url = id ? `${baseUrl}/api/graphs/${id}` : `${baseUrl}/api/graphs`;

    try {
        const response = await fetch(url, {
            method,
            headers: createApiHeaders(token),
            body: JSON.stringify(payload)
        });

        if (!response.ok) {
            const errorData = await response.json();
            throw new Error(errorData.message || t("save_graph_failed"));
        }

        const savedGraph = await response.json();

        if (id) {
            const index = window.AppData.graphs.findIndex(g => g.id == id);
            if (index > -1) window.AppData.graphs[ index ] = savedGraph;
        } else {
            window.AppData.graphs.push(savedGraph);
        }

        notifySuccess(t("graph_saved"));
        closeGraphModal();
        initSidebar();

    } catch (err) {
        notifyError(err.message);
    }
}

/**
 * Handles the submission of the stage creation/edit form.
 * @param {Event} e
 */
async function handleStageFormSubmit(e) {
    e.preventDefault();
    const token = await getApiToken();
    if (!token) return;

    const stageData = {
        name: document.getElementById("stage-modal-name").value,
        description: document.getElementById("stage-modal-description").value,
        reward_progress_points: parseInt(
            document.getElementById("stage-modal-points").value,
        ),
    };

    const url = `${baseUrl}/api/stages`;
    const method = "POST";

    try {
        const response = await fetch(url, {
            method,
            headers: createApiHeaders(token),
            body: JSON.stringify(stageData),
        });
        if (!response.ok) {
            if (response.status === 422) {
                const errorData = await response.json();
                const firstErrorKey = Object.keys(errorData.errors)[ 0 ];
                throw new Error(errorData.errors[ firstErrorKey ][ 0 ]);
            }
            throw new Error(`Server error: ${response.statusText}`);
        }
        const newStage = await response.json();
        window.AppData.stages.push(newStage);
        notifySuccess(
            t("stage_created", { name: newStage.name, number: newStage.number }),
        );
        closeStageModal();
    } catch (error) {
        console.error("Failed to save stage:", error);
        notifyError(t("error", { message: error.message }));
    }
}

/**
 * Resets the source node selection and its visual indicator.
 */
function resetSelection() {
    if (selectedSourceNode) {
        document
            .getElementById(selectedSourceNode)
            ?.classList.remove("selected");
    }
    selectedSourceNode = null;
}

/**
 * Updates the canvas cursor style based on the current mode.
 */
function updateCanvasCursor() {
    canvas.classList.remove(
        "add-mode",
        "delete-mode",
        "link-mode",
        "unlink-mode",
        "move-mode",
    );
    if (isAdmin && currentMode !== "view") {
        canvas.classList.add(`${currentMode}-mode`);
    }
}

/**
 * Hides the milestone info panel.
 */
function hideMilestoneInfo() {
    milestoneInfo.classList.remove("info-show");
    currentNodeId = null;
}

/**
 * Fetches and displays information for a given milestone.
 * @param {object} milestone The milestone object from the initial data.
 */
function showMilestonesInfo(milestone) {
    if (!milestone) return;

    milestoneInfo.classList.add("info-show");
    const loader = document.getElementById("info-loader");
    const content = document.getElementById("info-content");

    loader.style.display = "block";
    content.style.display = "none";
    setEditMode(false);

    fetch(`${baseUrl}/api/milestone/get/${milestone.id}`)
        .then((response) =>
            response.ok ? response.json() : Promise.reject("API Error"),
        )
        // .then(data => {
        //     return new Promise(resolve => {
        //         setTimeout(() => resolve(data), 1000 * 0.3);
        //     });
        // })
        .then((data) => {
            window.currentMilestoneData = data;
            milestoneInfo.querySelector("#milestoneIdDisplay").textContent =
                data.id;
            milestoneInfo.querySelector("#milestone-title").textContent =
                data.name;
            milestoneInfo.querySelector("#description").textContent =
                data.description;
            milestoneInfo.querySelector("#stageNumber").textContent =
                data.stage_id;
            milestoneInfo.querySelector("#reward_progress_points").textContent =
                data.reward_progress_points;

            const iconContentElement =
                milestoneInfo.querySelector("#iconContent");
            iconContentElement.title = t("milestone_id", { id: data.id });
            const firstUnlockImgUrl = data.unlocks && data.unlocks.length > 0
                ? data.unlocks[0].image_url
                : null;
            if (firstUnlockImgUrl) {
                iconContentElement.innerHTML = "";
                const popupImg = document.createElement("img");
                popupImg.src = firstUnlockImgUrl;
                popupImg.alt = data.name;
                popupImg.style.cssText = "width:100%;height:100%;object-fit:contain;";
                popupImg.addEventListener("error", () => {
                    iconContentElement.innerHTML = getIconSvgByType(data.icon_type);
                });
                iconContentElement.appendChild(popupImg);
            } else {
                iconContentElement.innerHTML = getIconSvgByType(data.icon_type);
            }

            const newItemsContainer =
                milestoneInfo.querySelector("#newItemsContainer");
            const requiredItemsContainer = milestoneInfo.querySelector(
                "#requiredItemsContainer",
            );

            milestoneInfo.dataset.milestoneId = data.id;

            updateItemsList(data.unlocks, "unlocks", newItemsContainer);
            updateItemsList(
                data.requirements,
                "requirements",
                requiredItemsContainer,
            );
        })
        .catch((err) => {
            console.error("Fetch Error:", err);
            milestoneInfo.querySelector("#milestone-title").textContent =
                t("load_error");
        })
        .finally(() => {
            loader.style.display = "none";
            content.style.display = "block";
            if (isAdmin) {
                document.querySelector(".admin-actions").style.display = "flex";
            }
        });
}

/**
 * Draws a line or curve between two nodes.
 * @param {string|number} nodeId1
 * @param {string|number} nodeId2
 */
function linkNodes(nodeId1, nodeId2) {
    const node1 = document.getElementById(nodeId1);
    const node2 = document.getElementById(nodeId2);
    if (!node1 || !node2) return;

    function getCenterRelativeToCanvas(div) {
        const centerX = parseInt(div.style.left) + div.offsetWidth / 2;
        const centerY = parseInt(div.style.top) + div.offsetHeight / 2;
        return { x: centerX, y: centerY };
    }

    const center1 = getCenterRelativeToCanvas(node1);
    const center2 = getCenterRelativeToCanvas(node2);

    const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("width", "100%");
    svg.setAttribute("height", "100%");
    svg.setAttribute(
        "style",
        "position: absolute; top: 0; left: 0; z-index: -1; pointer-events: none; overflow: visible;",
    );

    const path = document.createElementNS("http://www.w3.org/2000/svg", "path");

    path.classList.add("link-path");
    path.setAttribute("data-source-id", nodeId1);
    path.setAttribute("data-target-id", nodeId2);
    path.style.pointerEvents = "stroke";
    let d;
    if (center1.x === center2.x || center1.y === center2.y) {
        d = `M ${center1.x},${center1.y} L ${center2.x},${center2.y}`;
    } else {
        const midX = center1.x + (center2.x - center1.x) / 2;
        d = `M ${center1.x},${center1.y} L ${midX},${center1.y} L ${midX},${center2.y} L ${center2.x},${center2.y}`;
    }

    path.setAttribute("d", d);
    path.setAttribute("fill", "none");
    path.classList.add("line");

    svg.appendChild(path);
    canvas.appendChild(svg);
}

/**
 * Creates and returns a node element.
 * @param {object} milestone
 * @returns {HTMLElement}
 */
function createNode(milestone) {
    const node = document.createElement("div");
    node.className = "node";
    node.id = milestone.id;
    node.title = milestone.name;
    node.style.position = "absolute";
    const topLeftX = milestone.x * GRID_CELL_SPACING - NODE_ACTUAL_DIAMETER / 2;
    const topLeftY = milestone.y * GRID_CELL_SPACING - NODE_ACTUAL_DIAMETER / 2;
    node.style.left = `${topLeftX}px`;
    node.style.top = `${topLeftY}px`;

    const icon = document.createElement("div");
    icon.className = "icon";

    if (milestone.first_unlock_image_url) {
        const img = document.createElement("img");
        img.src = milestone.first_unlock_image_url;
        img.alt = milestone.name;
        img.style.width = "100%";
        img.style.height = "100%";
        img.style.objectFit = "contain";
        img.addEventListener("error", () => {
            icon.innerHTML = getIconSvgByType(milestone.icon_type);
        });
        icon.appendChild(img);
    } else {
        icon.innerHTML = getIconSvgByType(milestone.icon_type);
    }

    node.appendChild(icon);
    return node;
}

/**
 * Creates and appends a new input field for a banned recipe.
 * @param {string} value The initial value for the input field.
 */
function createBannedRecipeInput(value = "") {
    const div = document.createElement("div");
    div.className = "banned-recipe-field";
    div.style.display = "flex";
    div.style.gap = "10px";
    div.style.marginBottom = "5px";

    div.innerHTML = `
        <input type="text" class="banned-recipe-value" placeholder="${t("example_stick")}" value="${value}" required style="flex-grow: 1;">
        <button type="button" class="remove-btn">${t("remove")}</button>
    `;

    bannedRecipesContainer.appendChild(div);

    div.querySelector(".remove-btn").addEventListener("click", () => {
        div.remove();
    });
}

/**
 * Initial function to build the entire tree on page load.
 */
function buildTrees() {
    canvas.innerHTML = "";
    window.AppData.milestones
        .filter((m) => m.graph_id === currentGraphId)
        .forEach((milestone) => {
            canvas.appendChild(createNode(milestone));
        });
    redrawAllLinks();
    resizeCanvasToFitViewport();
}

/**
 * Removes all SVG lines and redraws them based on current data.
 */
function redrawAllLinks() {
    document.querySelectorAll(".canvas > svg").forEach((svg) => svg.remove());
    window.AppData.milestone_closure.forEach((closure) => {
        const sourceNode = document.getElementById(closure.milestone_id);
        const targetNode = document.getElementById(closure.descendant_id);
        if (sourceNode && targetNode && sourceNode.closest(".canvas")) {
            linkNodes(closure.milestone_id, closure.descendant_id);
        }
    });
}

/**
 * Dynamically resizes the canvas to ensure all nodes are visible.
 */
function resizeCanvasToFitViewport() {
    let maxX = 0,
        maxY = 0;
    document.querySelectorAll(".node").forEach((node) => {
        const x = parseInt(node.style.left || 0) + node.offsetWidth;
        const y = parseInt(node.style.top || 0) + node.offsetHeight;
        if (x > maxX) maxX = x;
        if (y > maxY) maxY = y;
    });

    const padding = 200;
    canvas.style.width = `${Math.max(window.innerWidth, maxX + padding)}px`;
    canvas.style.height = `${Math.max(window.innerHeight, maxY + padding)}px`;
}

// --- Admin Helper Functions ---

/**
 * Gets the Sanctum API token for authenticated requests. Caches the token.
 * @returns {Promise<string|null>}
 */
async function getApiToken() {
    if (apiToken) return apiToken;
    try {
        const response = await fetch(`${baseUrl}/api/auth/token/session`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrfToken,
            },
        });
        if (!response.ok) throw new Error("Token fetch failed");
        const data = await response.json();
        apiToken = data.token;
        return apiToken;
    } catch (error) {
        console.error("Token Error:", error);
        notifyError(t("auth_error"));
        return null;
    }
}

/**
 * Creates a standard set of headers for API requests.
 * @param {string} token
 * @returns {object}
 */
function createApiHeaders(token) {
    return {
        Authorization: `Bearer ${token}`,
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": csrfToken,
    };
}

/**
 * Handles exporting the stage data as a JSON file.
 */
async function handleExport() {
    const token = await getApiToken();
    if (!token) return;
    try {
        const res = await fetch(`${baseUrl}/api/stages/export`, {
            method: "POST",
            headers: createApiHeaders(token),
        });
        const data = await res.json();
        const blob = new Blob([ JSON.stringify(data, null, 2) ], {
            type: "application/json",
        });
        const url = URL.createObjectURL(blob);
        const a = document.createElement("a");
        a.href = url;

        const now = new Date();
        const date = now.toISOString().slice(0, 10);
        const time = now.toTimeString().slice(0, 5).replace(":", "-");

        a.download = `arffornia-stages-backup-${date}_${time}.json`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    } catch (err) {
        console.error("Export failed", err);
        notifyError(t("export_failed"));
    }
}

async function handleFileImport(event) {
    const file = event.target.files[ 0 ];
    if (!file) {
        return;
    }

    if (
        !confirm(
            t("confirm_import"),
        )
    ) {
        event.target.value = "";
        return;
    }

    const reader = new FileReader();
    reader.onload = async (e) => {
        const fileContent = e.target.result;

        try {
            JSON.parse(fileContent);

            const token = await getApiToken();
            if (!token) {
                notifyError(t("token_error"));
                return;
            }

            const response = await fetch(`${baseUrl}/api/stages/import`, {
                method: "POST",
                headers: createApiHeaders(token),
                body: fileContent,
            });

            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || t("import_failed_generic"));
            }

            notifySuccess(result.message);
            setTimeout(() => window.location.reload(), 1500);
        } catch (error) {
            console.error("Import Error:", error);
            notifyError(t("import_failed", { message: error.message }));
        } finally {
            event.target.value = "";
        }
    };

    reader.readAsText(file);
}

/**
 * Toggles the info panel between view and edit modes.
 * @param {boolean} editing
 */
function setEditMode(editing) {
    if (!isAdmin) {
        return;
    }

    isEditing = editing;
    const titleContainer = milestoneInfo.querySelector("#milestone-title");
    const descriptionContainer = milestoneInfo.querySelector("#description");
    const pointsContainer = milestoneInfo.querySelector(
        "#reward_progress_points",
    );
    const stageContainer = milestoneInfo.querySelector("#stageNumber");

    document.getElementById("editBtn").style.display = editing
        ? "none"
        : "inline-block";
    document.getElementById("saveBtn").style.display = editing
        ? "inline-block"
        : "none";
    document.getElementById("cancelBtn").style.display = editing
        ? "inline-block"
        : "none";

    if (editing) {
        const source = window.currentMilestoneSource;
        titleContainer.replaceChildren(
            localeField("input", "title-input", "EN", source.name),
            localeField("input", "title-fr-input", "FR", source.name_fr),
        );
        descriptionContainer.replaceChildren(
            localeField("textarea", "description-input", "EN", source.description),
            localeField("textarea", "description-fr-input", "FR", source.description_fr),
        );
        pointsContainer.innerHTML = `<input type="number" class="points-input" value="${window.currentMilestoneData.reward_progress_points}">`;
        stageContainer.innerHTML = `<input type="number" class="stage-input" value="${window.currentMilestoneData.stage_id}">`;
    } else if (window.currentMilestoneData) {
        titleContainer.textContent = window.currentMilestoneData.name;
        descriptionContainer.textContent =
            window.currentMilestoneData.description;
        pointsContainer.textContent =
            window.currentMilestoneData.reward_progress_points;
        stageContainer.textContent = window.currentMilestoneData.stage_id;
    }

    if (window.currentMilestoneData) {
        updateItemsList(
            window.currentMilestoneData.unlocks,
            "unlocks",
            milestoneInfo.querySelector("#newItemsContainer"),
        );
        updateItemsList(
            window.currentMilestoneData.requirements,
            "requirements",
            milestoneInfo.querySelector("#requiredItemsContainer"),
        );
    }
}

/**
 * The panel shows the visitor's locale; editing needs the stored English text, so fetch it in English.
 */
async function startEditing() {
    try {
        const response = await fetch(
            `${baseUrl}/api/milestone/get/${window.currentMilestoneData.id}?locale=en`,
        );
        if (!response.ok) throw new Error(response.statusText);
        window.currentMilestoneSource = await response.json();
    } catch (error) {
        notifyError(t("save_failed", { message: error.message }));
        return;
    }
    setEditMode(true);
}

function localeField(tag, className, locale, value) {
    const field = document.createElement(tag);
    field.className = className;
    field.lang = locale.toLowerCase();
    field.placeholder = locale;
    field.title = locale;
    if (tag === "input") field.type = "text";
    field.value = value ?? "";
    return field;
}

/**
 * Saves the edited milestone data via an API call.
 */
async function handleSave() {
    const token = await getApiToken();
    if (!token) return;

    const updatedData = {
        name: milestoneInfo.querySelector(".title-input").value,
        name_fr: milestoneInfo.querySelector(".title-fr-input").value || null,
        description: milestoneInfo.querySelector(".description-input").value,
        description_fr:
            milestoneInfo.querySelector(".description-fr-input").value || null,
        reward_progress_points: parseInt(
            milestoneInfo.querySelector(".points-input").value,
            10,
        ),
        stage_id: parseInt(
            milestoneInfo.querySelector(".stage-input").value,
            10,
        ),
    };

    try {
        const response = await fetch(
            `${baseUrl}/api/milestones/${window.currentMilestoneData.id}`,
            {
                method: "PUT",
                headers: createApiHeaders(token),
                body: JSON.stringify(updatedData),
            },
        );
        if (!response.ok) throw new Error("Save failed");
        const savedData = await response.json();

        window.currentMilestoneData = savedData;
        const milestoneInArray = milestones.find((m) => m.id == savedData.id);
        if (milestoneInArray) {
            Object.assign(milestoneInArray, savedData);
            document.getElementById(savedData.id).title = savedData.name;
        }

        setEditMode(false);
        console.log("Milestone updated successfully!");
    } catch (error) {
        console.error("Save Error:", error);
        notifyError(t("save_failed", { message: error.message }));
    }
}

/**
 * Starts dragging a node if in 'move' mode.
 * @param {MouseEvent} e
 */
function startDragNode(e) {
    if (currentMode !== "move" || !e.target.closest(".node")) return;

    isDraggingNode = true;
    draggedNode = e.target.closest(".node");

    const nodeRect = draggedNode.getBoundingClientRect();

    dragOffsetX = e.clientX - nodeRect.left;
    dragOffsetY = e.clientY - nodeRect.top;

    draggedNode.classList.add("dragging");
    canvas.style.cursor = "grabbing";
}

/**
 * Moves the node on the canvas.
 * @param {MouseEvent} e
 */
function dragNode(e) {
    if (!isDraggingNode || !draggedNode) return;

    e.preventDefault();
    const canvasRect = canvas.getBoundingClientRect();

    let newX = e.clientX - canvasRect.left - dragOffsetX;
    let newY = e.clientY - canvasRect.top - dragOffsetY;

    draggedNode.style.left = `${newX}px`;
    draggedNode.style.top = `${newY}px`;

    redrawAllLinks();
}

/**
 * Ends the drag operation, snaps to grid, and saves the new position.
 * @param {MouseEvent} e
 */
async function endDragNode(e) {
    if (!isDraggingNode || !draggedNode) return;

    const nodeId = draggedNode.id;
    draggedNode.classList.remove("dragging");
    canvas.style.cursor = "";

    const finalLeft = parseInt(draggedNode.style.left, 10);
    const finalTop = parseInt(draggedNode.style.top, 10);

    const gridX = Math.round(
        (finalLeft + NODE_ACTUAL_DIAMETER / 2) / GRID_CELL_SPACING,
    );
    const gridY = Math.round(
        (finalTop + NODE_ACTUAL_DIAMETER / 2) / GRID_CELL_SPACING,
    );

    const snappedLeft = gridX * GRID_CELL_SPACING - NODE_ACTUAL_DIAMETER / 2;
    const snappedTop = gridY * GRID_CELL_SPACING - NODE_ACTUAL_DIAMETER / 2;
    draggedNode.style.left = `${snappedLeft}px`;
    draggedNode.style.top = `${snappedTop}px`;

    redrawAllLinks();

    try {
        const token = await getApiToken();
        if (!token) throw new Error("API token not available.");

        await fetch(`${baseUrl}/api/milestones/${nodeId}/position`, {
            method: "PUT",
            headers: createApiHeaders(token),
            body: JSON.stringify({ x: gridX, y: gridY }),
        });

        const milestoneData = milestones.find((m) => m.id == nodeId);
        if (milestoneData) {
            milestoneData.x = gridX;
            milestoneData.y = gridY;
        }
        console.log(`Node ${nodeId} moved to (${gridX}, ${gridY})`);
    } catch (error) {
        console.error("Failed to update node position:", error);
        notifyError(t("position_failed"));
    } finally {
        isDraggingNode = false;
        draggedNode = null;
    }
}

function updateItemsList(items, type, container) {
    if (!container) return;

    const list = container.querySelector("ul");
    if (!list) {
        console.error(
            `Could not find a 'ul' inside the provided container for type '${type}'.`,
            container,
        );
        return;
    }

    list.innerHTML = "";
    const addBtnId = `add-${type}-btn`;

    if (isEditing) {
        container.insertAdjacentHTML(
            "afterbegin",
            `<button class="item-action-btn" id="${addBtnId}">${t("add_new")}</button>`,
        );
        document
            .getElementById(addBtnId)
            .addEventListener("click", () => openItemModal(type));
    } else {
        document.getElementById(addBtnId)?.remove();
    }

    if (items && items.length > 0) {
        items.forEach((item) => {
            const li = document.createElement("li");
            li.dataset.itemId = item.id;
            let itemText = `
                <img src="${item.image_url}" onerror="this.src='${window.AppData.baseUrl}/images/Crafting_Table.png'" width="32" height="32" style="vertical-align: middle;">
                <span>${item.display_name}</span>`;
            if (type === "requirements") {
                itemText += `<span> — x${item.amount}</span>`;
            }
            // else if (type === 'unlocks') {
            //     itemText += `<span> (Prix: ${item.shop_price || 'N/A'})</span>`;
            // }

            li.innerHTML = itemText;

            if (isEditing) {
                const actionsDiv = document.createElement("div");
                actionsDiv.className = "item-actions-inline";
                let buttons = `
                    <button class="item-action-btn edit" data-item-id="${item.id}" data-item-type="${type}">${t("edit")}</button>
                    <button class="item-action-btn delete" data-item-id="${item.id}" data-item-type="${type}">${t("delete")}</button>
                `;

                if (type === "unlocks") {
                    buttons += `<button class="recipe-edit-btn" data-unlock-id="${item.id}">${t("recipe")}</button>`;
                }

                actionsDiv.innerHTML = buttons;
                li.appendChild(actionsDiv);
            }
            list.appendChild(li);
        });
    } else {
        list.innerHTML = `<li>${t(type === "unlocks" ? "no_unlocks" : "no_requirements")}</li>`;
    }
}

function openItemModal(type, itemId = null) {
    itemModal.classList.remove("modal-hidden");
    itemForm.reset();
    bannedRecipesContainer.innerHTML = "";

    document.getElementById("modal-item-type").value = type;
    document.getElementById("unlock-fields").style.display =
        type === "unlocks" ? "block" : "none";
    document.getElementById("requirement-fields").style.display =
        type === "requirements" ? "block" : "none";

    if (itemId) {
        document.getElementById("modal-title").textContent =
            t(type === "unlocks" ? "edit_unlock" : "edit_requirement");
        document.getElementById("modal-item-id").value = itemId;

        const itemData = window.currentMilestoneData[ type ].find(
            (i) => i.id === itemId,
        );
        if (!itemData) return;

        document.getElementById("modal-item-id-input").value = itemData.item_id;
        document.getElementById("modal-display-name").value =
            itemData.display_name;
        document.getElementById("modal-image-path").value = itemData.image_path;

        if (type === "unlocks") {
            if (Array.isArray(itemData.recipes_to_ban)) {
                itemData.recipes_to_ban.forEach((recipeId) =>
                    createBannedRecipeInput(recipeId),
                );
            }

            if (bannedRecipesContainer.childElementCount === 0) {
                createBannedRecipeInput(itemData.item_id);
            }

            document.getElementById("modal-shop-price").value =
                itemData.shop_price;
        } else {
            document.getElementById("modal-amount").value = itemData.amount;
        }
    } else {
        document.getElementById("modal-title").textContent =
            t(type === "unlocks" ? "add_unlock" : "add_requirement");
        document.getElementById("modal-item-id").value = "";

        if (type === "unlocks") {
            createBannedRecipeInput();
        }
    }
}

function closeItemModal() {
    itemModal.classList.add("modal-hidden");
}

function openRecipeModal(unlockId) {
    recipeModal.classList.remove("modal-hidden");
    recipeForm.reset();
    document.getElementById("recipe-modal-unlock-id").value = unlockId;
    document.getElementById("recipe-ingredients-container").innerHTML = "";
    document.getElementById("recipe-results-container").innerHTML = "";

    const unlockData = window.currentMilestoneData.unlocks.find(
        (u) => u.id == unlockId,
    );
    if (unlockData && unlockData.recipe) {
        const recipe = unlockData.recipe;

        document.getElementById("recipe-energy").value = recipe.energy;
        document.getElementById("recipe-time").value = recipe.time;

        recipe.ingredients.forEach((ing) => {
            if (ing) {
                addIngredientField(ing);
            }
        });

        if (Array.isArray(recipe.result)) {
            recipe.result.forEach((res) => addResultField(res));
        } else {
            addResultField(recipe.result);
        }
    } else {
        addIngredientField();
        addResultField();
    }
}

function closeRecipeModal() {
    recipeModal.classList.add("modal-hidden");
}

function addIngredientField(ingredient = {}) {
    const container = document.getElementById("recipe-ingredients-container");
    const div = document.createElement("div");
    div.className = "ingredient-field";

    const safeIngredient = ingredient || {};
    const type = safeIngredient.tag ? "tag" : "item";
    const value = safeIngredient.tag || safeIngredient.item || "";

    div.innerHTML = `
        <select class="ingredient-type">
            <option value="item" ${type === "item" ? "selected" : ""}>${t("type_item")}</option>
            <option value="tag" ${type === "tag" ? "selected" : ""}>${t("type_tag")}</option>
        </select>
        <input type="text" class="ingredient-value" placeholder="${t("example_diamond")}" value="${value}" required>
        <input type="number" class="ingredient-count" min="1" value="${safeIngredient.count || 1}">
        <button type="button" class="remove-ingredient-btn">${t("remove")}</button>
    `;

    container.appendChild(div);

    div.querySelector(".remove-ingredient-btn").addEventListener(
        "click",
        () => {
            div.remove();
        },
    );
}

async function handleRecipeFormSubmit(e) {
    e.preventDefault();
    const unlockId = document.getElementById("recipe-modal-unlock-id").value;
    const token = await getApiToken();
    if (!token) return;

    const ingredients = [];
    document.querySelectorAll(".ingredient-field").forEach((field) => {
        const type = field.querySelector(".ingredient-type").value;
        const value = field.querySelector(".ingredient-value").value;
        const count = parseInt(
            field.querySelector(".ingredient-count").value,
            10,
        );
        if (value) {
            ingredients.push({ [ type ]: value, count });
        }
    });

    const results = [];
    document.querySelectorAll(".result-field").forEach((field) => {
        const item = field.querySelector(".result-item").value;
        const count = parseInt(field.querySelector(".result-count").value, 10);
        if (item) {
            results.push({ item, count });
        }
    });

    const recipeData = {
        ingredients,
        result: results,
        energy:
            parseInt(document.getElementById("recipe-energy").value, 10) ||
            null,
        time:
            parseInt(document.getElementById("recipe-time").value, 10) || null,
    };

    try {
        const response = await fetch(
            `${baseUrl}/api/unlocks/${unlockId}/recipe`,
            {
                method: "POST",
                headers: createApiHeaders(token),
                body: JSON.stringify(recipeData),
            },
        );

        if (!response.ok) {
            const errorData = await response.json();
            throw new Error(errorData.message || t("save_recipe_failed"));
        }

        // Re-fetch milestone details to get updated recipe data
        showMilestonesInfo(
            milestones.find((m) => m.id == window.currentMilestoneData.id),
        );
        closeRecipeModal();
        notifySuccess(t("recipe_saved"));
    } catch (error) {
        console.error("Save Recipe Error:", error);
        notifyError(t("error", { message: error.message }));
    }
}

function addResultField(result = {}) {
    const container = document.getElementById("recipe-results-container");
    const div = document.createElement("div");
    div.className = "result-field";

    div.innerHTML = `
        <input type="text" class="result-item" placeholder="${t("example_diamond")}" value="${result.item || ""}" required>
        <input type="number" class="result-count" min="1" value="${result.count || 1}">
        <button type="button" class="remove-btn">${t("remove")}</button>
    `;

    container.appendChild(div);

    div.querySelector(".remove-btn").addEventListener("click", () => {
        div.remove();
    });
}

function resetView() {
    const bgElement = document.querySelector(".bg");

    const rootNode = window.AppData.milestones.find(m => m.graph_id === currentGraphId && m.stage_number === 1);

    if (!rootNode) {
        canvas.style.left = "0px";
        canvas.style.top = "0px";
        bgElement.style.backgroundPosition = "0px 0px";
        return;
    }

    const rootPxX = rootNode.x * GRID_CELL_SPACING;
    const rootPxY = rootNode.y * GRID_CELL_SPACING;

    const screenCenterY = window.innerHeight / 2;
    const screenLeftX = window.innerWidth * 0.2;

    const finalX = screenLeftX - rootPxX;
    const finalY = screenCenterY - rootPxY;

    canvas.style.left = `${finalX}px`;
    canvas.style.top = `${finalY}px`;
    bgElement.style.backgroundPosition = `${finalX}px ${finalY}px`;
}

function initSidebar() {
    const container = document.getElementById("category-container");
    container.innerHTML = '';
    const searchInput = document.getElementById("graph-search");

    // Default Category that holds everything
    const categoriesMap = {};

    graphs.forEach((graph) => {
        const cats =
            graph.categories && graph.categories.length > 0
                ? graph.categories
                : [];
        cats.forEach((cat) => {
            const cleanCat = cat.trim();
            if (cleanCat !== "") {
                if (!categoriesMap[ cleanCat ]) categoriesMap[ cleanCat ] = [];
                categoriesMap[ cleanCat ].push(graph);
            }
        });
    });

    categoriesMap[ "All" ] = [ ...graphs ];

    for (const [ category, graphList ] of Object.entries(categoriesMap)) {
        const groupWrapper = document.createElement("div");
        groupWrapper.className = "category-group-wrapper";
        groupWrapper.dataset.categoryName = category.toLowerCase();

        const header = document.createElement("div");
        header.className = "category-header";

        // Find image: first unlock of first node of first graph in this category
        const firstGraph = graphList[0];
        const firstMilestone = firstGraph
            ? window.AppData.milestones.find(m => m.graph_id === firstGraph.id)
            : null;
        const categoryImgUrl = firstMilestone && firstMilestone.first_unlock_image_url
            ? firstMilestone.first_unlock_image_url
            : null;

        if (categoryImgUrl) {
            const catImg = document.createElement("img");
            catImg.src = categoryImgUrl;
            catImg.alt = category;
            catImg.style.width = "20px";
            catImg.style.height = "20px";
            catImg.style.objectFit = "contain";
            catImg.style.marginRight = "6px";
            catImg.style.verticalAlign = "middle";
            catImg.addEventListener("error", () => { catImg.style.display = "none"; });
            header.appendChild(catImg);
        }

        const headerText = document.createTextNode(category);
        header.appendChild(headerText);

        const listDiv = document.createElement("div");
        listDiv.className = "category-group";

        graphList.forEach((graph) => {
            const tab = document.createElement("div");
            tab.className = "graph-tab";
            tab.dataset.graphId = graph.id;
            tab.dataset.graphName = graph.name.toLowerCase();

            // Try to use the first unlock image of the first milestone of this graph
            const firstMilestone = window.AppData.milestones.find(m => m.graph_id === graph.id);
            const firstUnlockImg = firstMilestone && firstMilestone.first_unlock_image_url
                ? firstMilestone.first_unlock_image_url
                : null;

            // Build icon_item_id candidate paths as fallback
            const modId = graph.icon_item_id.split(":")[0];
            const itemName = graph.icon_item_id.split(":")[1] || "";
            const displayName = itemName.split("_").map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(" ");
            const encodeSegment = (path) => {
                const slash = path.indexOf("/");
                if (slash !== -1) {
                    return path.slice(0, slash + 1) + encodeURIComponent(path.slice(slash + 1));
                }
                return encodeURIComponent(path);
            };
            const candidates = [
                encodeSegment(`${modId}/${displayName}_128x128.png`),
                encodeSegment(`${modId}/${displayName}_168x168.png`),
                encodeSegment(`${modId}/${displayName}_36x36.png`),
                encodeSegment(`${modId}/${displayName}.png`),
                encodeSegment(`${modId}/${itemName}_128x128.png`),
                encodeSegment(`${modId}/${itemName}_168x168.png`),
                encodeSegment(`${modId}/${itemName}_36x36.png`),
                encodeSegment(`${modId}_${itemName}_128x128.png`),
                encodeSegment(`${modId}_${itemName}_168x168.png`),
                encodeSegment(`${modId}_${itemName}_36x36.png`),
                encodeSegment(`${modId}/${itemName}.png`),
                encodeSegment(`${modId}_${itemName}.png`),
            ];
            const fallbackChain = `const list=JSON.parse(this.dataset.candidates || '[]'); if(list.length > 0){this.src='${window.AppData.baseUrl}/images/item_textures/'+list[0]; this.dataset.candidates=JSON.stringify(list.slice(1));}else{this.src='${window.AppData.baseUrl}/images/Crafting_Table.png'; this.onerror=null;}`;

            if (firstUnlockImg) {
                // First unlock image, with full icon_item_id chain as fallback
                tab.innerHTML = `<img src="${firstUnlockImg}" data-candidates='${JSON.stringify(candidates)}' onerror="${fallbackChain}"> <span class="graph-tab-text" title="${graph.name}">${graph.name}</span>`;
            } else {
                // No unlock found — fall back to icon_item_id candidates directly
                tab.innerHTML = `<img src="${window.AppData.baseUrl}/images/item_textures/${candidates[0]}" data-candidates='${JSON.stringify(candidates.slice(1))}' onerror="${fallbackChain}"> <span class="graph-tab-text" title="${graph.name}">${graph.name}</span>`;
            }

            tab.addEventListener("click", () => switchGraph(graph.id));
            listDiv.appendChild(tab);
        });


        groupWrapper.appendChild(header);
        groupWrapper.appendChild(listDiv);
        container.appendChild(groupWrapper);

        // Collapse/Expand functionality
        listDiv.style.maxHeight = listDiv.scrollHeight + "px";
        listDiv.style.opacity = "1";
        listDiv.style.overflow = "hidden";
        listDiv.style.transition = "max-height 0.35s ease, opacity 0.3s ease";

        if (category === "All") {
            listDiv.style.maxHeight = "0px";
            listDiv.style.opacity = "0";
            header.classList.add("collapsed");
        } else {
            listDiv.style.maxHeight = listDiv.scrollHeight + "px";
            listDiv.style.opacity = "1";
        }

        header.addEventListener("click", () => {
            const isCollapsed = listDiv.style.maxHeight === "0px";
            if (isCollapsed) {
                listDiv.style.maxHeight = listDiv.scrollHeight + "px";
                listDiv.style.opacity = "1";
                header.classList.remove("collapsed");
            } else {
                listDiv.style.maxHeight = "0px";
                listDiv.style.opacity = "0";
                header.classList.add("collapsed");
            }
        });
    }

    // Search functionality
    if (searchInput) {
        const newSearchInput = searchInput.cloneNode(true);
        searchInput.parentNode.replaceChild(newSearchInput, searchInput);

        newSearchInput.addEventListener("input", (e) => {
            const term = e.target.value.toLowerCase();

            document
                .querySelectorAll(".category-group-wrapper")
                .forEach((wrapper) => {
                    const categoryName = wrapper.dataset.categoryName;
                    let hasVisibleTab = false;

                    wrapper.querySelectorAll(".graph-tab").forEach((tab) => {
                        const graphName = tab.dataset.graphName;
                        if (
                            graphName.includes(term) ||
                            categoryName.includes(term)
                        ) {
                            tab.style.display = "flex";
                            hasVisibleTab = true;
                        } else {
                            tab.style.display = "none";
                        }
                    });

                    wrapper.style.display = hasVisibleTab ? "block" : "none";
                });
        });
    }

    const savedGraph = localStorage.getItem("lastGraphId");
    if (savedGraph && window.AppData.graphs.find((g) => g.id == savedGraph)) {
        switchGraph(parseInt(savedGraph));
    } else if (window.AppData.graphs.length > 0) {
        switchGraph(window.AppData.graphs[ 0 ].id);
    }
}

function switchGraph(graphId) {
    currentGraphId = graphId;
    localStorage.setItem("lastGraphId", graphId);

    document
        .querySelectorAll(".graph-tab")
        .forEach((t) => t.classList.remove("active"));
    document
        .querySelectorAll(`.graph-tab[data-graph-id="${graphId}"]`)
        .forEach((t) => t.classList.add("active"));

    buildTrees();
    resetView();
}

// --- Initialisation ---
document.addEventListener("DOMContentLoaded", function () {
    initSidebar();
    setupEventListeners();
});
