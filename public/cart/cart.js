
'use strict';

const cartEndpoint = '/api/cart';
const cartTable = document.getElementById('cart-items');
const cartTotal = document.getElementById('cart-total');
const message = document.getElementById('message');

function formatPrice(value) {
    return Number(value).toFixed(2);
}

function displayCartError(error) {
    const errors = {
        AUTH_REQUIRED: 'Please log in to access your cart.',
        PRODUCT_NOT_FOUND: 'The selected product does not exist.',
        NOT_FOUND: 'The cart item could not be found.',
        VALIDATION: 'Please enter a valid product ID and quantity.'
    };

    showBanner(errors[error] || 'Something went wrong.');
}

// Send requests using the shared API helper.
async function cartRequest(path, method = 'GET', data = null) {
    hideBanner();

    const options = {
        method: method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json'
        }
    };

    if (data !== null) {
        options.body = JSON.stringify(data);
    }

    const response = await apiFetch(path, options);

    if (!response) {
        return null;
    }

    try {
        const result = await response.json();

        if (!response.ok) {
            displayCartError(result.error);
            return null;
        }

        return result;
    } catch (error) {
        showBanner('Unable to read the server response.');
        return null;
    }
}

// Display all cart items.
async function loadCart() {
    const result = await cartRequest(cartEndpoint);

    if (!result) {
        return;
    }

    cartTable.innerHTML = '';
    cartTotal.textContent = formatPrice(result.total);

    if (result.data.length === 0) {
        const row = cartTable.insertRow();
        const cell = row.insertCell();

        cell.colSpan = 5;
        cell.textContent = 'Your shopping cart is empty.';
        return;
    }

    result.data.forEach(function (item) {
        const row = cartTable.insertRow();

        row.insertCell().textContent = item.product_id;

        row.insertCell().textContent =
            '$' + formatPrice(item.unit_price);

        const quantityCell = row.insertCell();
        const quantityInput = document.createElement('input');

        quantityInput.type = 'number';
        quantityInput.min = '1';
        quantityInput.step = '1';
        quantityInput.value = item.qty;

        quantityCell.appendChild(quantityInput);

        row.insertCell().textContent =
            '$' + formatPrice(item.subtotal);

        const actionCell = row.insertCell();

        const updateButton = document.createElement('button');
        updateButton.textContent = 'Update';

        updateButton.addEventListener('click', function () {
            updateQuantity(item.id, Number(quantityInput.value));
        });

        const removeButton = document.createElement('button');
        removeButton.textContent = 'Remove';
        removeButton.className = 'remove';
        removeButton.style.marginLeft = '8px';

        removeButton.addEventListener('click', function () {
            removeItem(item.id);
        });

        actionCell.appendChild(updateButton);
        actionCell.appendChild(removeButton);
    });
}

// Add a product.
async function addProduct(productId, quantity) {
    message.textContent = '';

    const result = await cartRequest(cartEndpoint, 'POST', {
        product_id: productId,
        qty: quantity
    });

    if (result) {
        message.textContent = 'Product added successfully.';
        await loadCart();
    }
}

// Update a cart item's quantity.
async function updateQuantity(itemId, quantity) {
    message.textContent = '';

    if (!Number.isInteger(quantity) || quantity < 1) {
        showBanner('Quantity must be a positive integer.');
        return;
    }

    const result = await cartRequest(
        cartEndpoint + '/' + itemId,
        'PATCH',
        { qty: quantity }
    );

    if (result) {
        message.textContent = 'Quantity updated successfully.';
        await loadCart();
    }
}

// Remove a cart item.
async function removeItem(itemId) {
    message.textContent = '';

    const result = await cartRequest(
        cartEndpoint + '/' + itemId,
        'DELETE'
    );

    if (result) {
        message.textContent = 'Product removed successfully.';
        await loadCart();
    }
}

// Handle the add-product form.
document.getElementById('add-form')
    .addEventListener('submit', async function (event) {
        event.preventDefault();

        const productId = Number(
            document.getElementById('product-id').value
        );

        const quantity = Number(
            document.getElementById('quantity').value
        );

        if (!Number.isInteger(productId) || productId < 1 ||
            !Number.isInteger(quantity) || quantity < 1) {
            showBanner('Please enter valid positive integers.');
            return;
        }

        await addProduct(productId, quantity);
    });

document.addEventListener('DOMContentLoaded', loadCart);
