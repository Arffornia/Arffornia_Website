import { toast } from "./toasts.ts";
import { t } from "./i18n.js";

/**
 * Stores the Sanctum API token to avoid repeated requests.
 * @type {string|null}
 */
let apiToken = null;

const formatPrice = (price) => Number(price).toLocaleString(document.documentElement.lang);
const { csrfToken, baseUrl, isAuth, itemIds, initialItemId, i18n } = window.AppData;
const arffs = (price) => t(i18n, 'arffs', { count: formatPrice(price) });

document.addEventListener('DOMContentLoaded', () => {
    let currentItemId = null;

    const shopItems = document.querySelectorAll('.shop-item');
    const detailsContent = document.getElementById('item-details-content');
    const detailsLoader = document.getElementById('item-details-loader');

    /**
     * Displays the details of an item in the panel.
     * @param {string} itemId The ID of the item to display.
     */
    const showDetails = (itemId) => {
        currentItemId = itemId;
        detailsContent.style.display = 'none';
        detailsLoader.style.display = 'flex';

        fetch(`${baseUrl}/api/shop/item/${itemId}`)
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => new Promise(resolve => setTimeout(() => resolve(data), 300)))
            .then(item => {
                populateDetails(item);
                detailsLoader.style.display = 'none';
                detailsContent.style.display = 'flex';
            })
            .catch(error => {
                console.error('Error fetching item details:', error);
                detailsLoader.innerHTML = `<p class="error-message">${t(i18n, 'load_failed')}</p>`;
            });
    };

    /**
     * Populates the details panel with item information.
     * @param {object} item The item object.
     */
    const populateDetails = (item) => {
        document.getElementById('details-image').src = item.img_url;
        document.getElementById('details-name').textContent = item.name;
        document.getElementById('details-description').textContent = item.description;

        const priceContainer = document.getElementById('details-price');
        if (item.promo_price > 0 && item.promo_price < item.real_price) {
            priceContainer.innerHTML = `<span class="item-price-sale">${formatPrice(item.real_price)}</span> ${arffs(item.promo_price)}`;
        } else {
            priceContainer.textContent = arffs(item.real_price);
        }

        const buyButton = document.getElementById('buy-button');
        if (buyButton) {
            buyButton.dataset.itemId = item.id;
            buyButton.disabled = !isAuth;
            buyButton.title = isAuth ? '' : t(i18n, 'login_required');
        }
    };

    const showFirstItem = () => {
        if (itemIds.length > 0) showDetails(itemIds[0]);
    };

    /**
     * Handles the purchase of an item.
     * @param {MouseEvent} event
     */
    const handleBuy = async (event) => {
        event.preventDefault();
        const buyButton = event.target;
        const itemId = buyButton.dataset.itemId;

        const originalText = buyButton.textContent;
        buyButton.textContent = t(i18n, 'processing');
        buyButton.disabled = true;

        try {
            const token = await getApiToken();
            if (!token) return;
            const response = await fetch(`${baseUrl}/shop/buy/${itemId}`, {
                method: 'POST',
                headers: createApiHeaders(token),
            });
            const result = await response.json();
            const image = document.getElementById('details-image');
            const icon = image?.getAttribute('src') ? image.src : 'crate';
            toast(result.success ? { type: 'reward', message: result.message, icon } : { type: 'error', message: result.message });
        } catch (error) {
            console.error('Purchase error:', error);
            toast({ type: 'error', message: t(i18n, 'unexpected_error') });
        } finally {
            buyButton.textContent = originalText;
            buyButton.disabled = false;
        }
    };

    shopItems.forEach(item => {
        item.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const itemId = item.dataset.itemId;
            if (itemId && itemId !== currentItemId) {
                showDetails(itemId);
            }
        });
    });

    const buyButton = document.getElementById('buy-button');
    if (buyButton) {
        buyButton.addEventListener('click', handleBuy);
    }

    if (initialItemId) {
        showDetails(initialItemId);
    } else {
        showFirstItem();
    }
});

/**
 * Gets the Sanctum API token for authenticated requests. Caches the token.
 * @returns {Promise<string|null>}
 */
async function getApiToken() {
    if (apiToken || !isAuth) return apiToken;
    try {
        const response = await fetch(`${baseUrl}/api/auth/token/session`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        });
        if (!response.ok) throw new Error('Token fetch failed');
        const data = await response.json();
        apiToken = data.token;
        return apiToken;
    } catch (error) {
        console.error("Token Error:", error);
        toast({ type: 'error', message: t(i18n, 'auth_error') });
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
        'Authorization': `Bearer ${token}`,
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken,
    };
}
