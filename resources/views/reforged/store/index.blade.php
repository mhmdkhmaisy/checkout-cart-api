@extends('layouts.public')

{{-- Aragon Reforged store. Same data and behaviour as store/index.blade.php:
     $products, $categories, $promotions, $userProgress, $alerts; session('cart_user');
     endpoints /store/{set-user,clear-user,add-to-cart,cart,update-cart,remove-from-cart/{id},clear-cart}
     and POST /api/checkout (PayPal opens in a new tab; crypto goes through a Discord ticket). --}}

@section('title', 'Store - Aragon Reforged')
@section('description', 'Support Aragon Reforged and get exclusive items, delivered to your account in-game.')

@php
    $cartUser = session('cart_user');
    $sprite = fn ($id) => asset('assets/items/' . $id . '.png');
    $alertStyle = [
        'HOT' => ['class' => 'rf-ticker-hot', 'tag' => 'rf-tag-crimson', 'icon' => 'fa-fire'],
        'LIMITED' => ['class' => 'rf-ticker-limited', 'tag' => 'rf-tag-gold', 'icon' => 'fa-hourglass-half'],
        'NEW' => ['class' => 'rf-ticker-new', 'tag' => 'rf-tag-blue', 'icon' => 'fa-star'],
    ];
@endphp

@section('hero')
<section class="rf-pagehead">
    <img class="rf-pagehead-emblem" src="{{ asset('assets/reforged/logo.png') }}" alt="" width="184" height="158">
    <div class="rf-wrap">
        <div class="rf-pagehead-kicker">Support the server</div>
        <h1>The Aragon Store</h1>
        <p>Every purchase keeps Aragon running. Items are delivered to your account and claimed in-game.</p>
        <ol class="rf-steps">
            <li>Enter your username</li>
            <li>Add items to your basket</li>
            <li>Pay securely with PayPal</li>
            <li>Type <code>::claimdonation</code> in-game</li>
        </ol>
    </div>
</section>
@endsection

@section('content')
<div class="rf-store-page {{ $cartUser ? 'has-user' : '' }}" id="rf-store-page">

    @if (isset($alerts) && $alerts->count() > 0)
        <div class="rf-store-alerts">
            @foreach ($alerts as $alert)
                @php $style = $alertStyle[$alert->type] ?? ['class' => '', 'tag' => '', 'icon' => 'fa-bullhorn']; @endphp
                <div class="rf-panel rf-ticker {{ $style['class'] }}">
                    <span class="rf-tag {{ $style['tag'] }}"><i class="fas {{ $style['icon'] }}"></i> {{ $alert->type }}</span>
                    <span class="rf-ticker-text">{{ $alert->text }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if ($promotions->count() > 0)
        <div class="rf-heading">
            <h2>Active Promotions</h2>
            <span class="rf-heading-line"></span>
        </div>
        <div class="rf-promos">
            @foreach ($promotions as $promo)
                @php $progress = collect($userProgress)->firstWhere('promo.id', $promo->id); @endphp
                <article class="rf-panel rf-promo">
                    <div class="rf-promo-top">
                        <h3><i class="fas fa-trophy"></i>{{ $promo->title }}</h3>
                        <span class="rf-tag rf-tag-gold">{{ strtoupper($promo->bonus_type) }}</span>
                    </div>
                    <p class="rf-promo-desc">{{ $promo->description }}</p>
                    <div class="rf-promo-req"><i class="fas fa-coins" style="color: var(--rf-gold);"></i> Spend <b>${{ number_format($promo->min_amount, 2) }}</b> or more</div>

                    @if ($progress && $cartUser)
                        <div class="rf-xp">
                            <div class="rf-xp-label">
                                <span>Your progress</span>
                                <b>${{ number_format($progress['progress_amount'] ?? 0, 2) }} / ${{ number_format($promo->min_amount, 2) }}</b>
                            </div>
                            <div class="rf-xp-bar"><div class="rf-xp-fill" style="width: {{ min(100, $progress['progress_percent'] ?? 0) }}%;"></div></div>
                            @if ($progress['can_claim'] ?? false)
                                <div class="rf-promo-done"><i class="fas fa-check-circle"></i> Goal reached! Log in to claim your rewards in-game.</div>
                            @endif
                        </div>
                    @endif

                    <div class="rf-promo-foot">
                        <span><i class="far fa-clock"></i> {{ $promo->time_remaining }}</span>
                        @if ($promo->global_claim_limit)
                            @php $eligibleUsersCount = $promo->claims()->where('total_spent_during_promo', '>=', $promo->min_amount)->count(); @endphp
                            <span><i class="fas fa-users"></i> {{ $eligibleUsersCount }} / {{ $promo->global_claim_limit }} claimed</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    <div class="rf-panel rf-store-toolbar">
        <div class="rf-chips" role="tablist" aria-label="Categories">
            <button type="button" class="rf-chip category-btn active" data-category="all"><i class="fas fa-border-all"></i> All Items</button>
            @foreach ($categories as $category)
                <button type="button" class="rf-chip category-btn" data-category="{{ $category->id }}">{{ $category->name }}</button>
            @endforeach
        </div>
        <div class="rf-view-toggle">
            <button type="button" class="rf-icon-btn view-toggle-btn active" data-view="grid" aria-label="Grid view"><i class="fas fa-grip"></i></button>
            <button type="button" class="rf-icon-btn view-toggle-btn" data-view="list" aria-label="List view"><i class="fas fa-list"></i></button>
        </div>
    </div>

    <div class="rf-store">
        {{-- Products --}}
        <section aria-labelledby="category-title">
            <div class="rf-store-title"><i class="fas fa-gem"></i> <span id="category-title">Showing all items</span></div>

            <div id="products-container" class="rf-products">
                @forelse ($products as $product)
                    @php
                        $inStock = $product->qty_unit > 0;
                        $isBundle = $product->bundleItems->count() > 0;
                    @endphp
                    <div class="rf-panel rf-product product-card" data-category="{{ $product->category_id ?? 'none' }}">
                        <div class="rf-product-flags">
                            <span>@if ($isBundle)<span class="rf-tag rf-tag-gold"><i class="fas fa-box-open"></i> Bundle</span>@endif</span>
                            <span>@if ($product->category)<span class="rf-tag">{{ $product->category->name }}</span>@endif</span>
                        </div>

                        <span class="rf-slot">
                            <img src="{{ $sprite($product->item_id) }}" alt="{{ $product->product_name }}" width="32" height="32"
                                 onerror="this.replaceWith(Object.assign(document.createElement('i'), {className: 'fas fa-gem rf-slot-missing'}))">
                        </span>

                        <div class="rf-product-name">{{ $product->product_name }}</div>
                        <div class="rf-price">${{ number_format($product->price, 2) }}</div>
                        <div class="rf-stock {{ $inStock ? 'in-stock' : 'out-of-stock' }}"><i class="fas fa-circle"></i> {{ $inStock ? 'In stock' : 'Out of stock' }}</div>

                        @if ($isBundle)
                            <button type="button" onclick="toggleBundle({{ $product->id }})" class="rf-bundle-toggle">
                                <i class="fas fa-chevron-down" id="bundle-icon-{{ $product->id }}"></i> View contents ({{ $product->bundleItems->count() }})
                            </button>
                            <div class="bundle-items" id="bundle-{{ $product->id }}">
                                <div class="rf-bundle-grid">
                                    @foreach ($product->bundleItems as $item)
                                        <span class="rf-slot" title="{{ $item->qty_unit }}x">
                                            <span class="rf-stack">{{ $item->qty_unit }}</span>
                                            <img src="{{ $sprite($item->item_id) }}" alt="Item" width="32" height="32"
                                                 onerror="this.replaceWith(Object.assign(document.createElement('i'), {className: 'fas fa-gem rf-slot-missing'}))">
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="rf-buy {{ $inStock ? '' : 'is-disabled' }}">
                            <input type="number" value="1" min="1" class="rf-qty quantity-input" id="quantity-{{ $product->id }}" aria-label="Quantity">
                            <button type="button" onclick="addToCart({{ $product->id }})"
                                    class="rf-btn rf-btn-primary add-to-cart-btn"
                                    data-product-id="{{ $product->id }}"
                                    style="{{ $cartUser ? '' : 'display: none;' }}"
                                    {{ $inStock ? '' : 'disabled' }}>
                                <i class="fas fa-cart-plus"></i> Add
                            </button>
                        </div>
                        <div class="rf-buy-hint">Set your username in the basket to buy.</div>
                    </div>
                @empty
                    <div class="rf-panel rf-empty"><i class="fas fa-store-slash"></i>The store is empty right now.</div>
                @endforelse
            </div>
        </section>

        {{-- Basket --}}
        <aside class="rf-basket" id="rf-basket">
            <section class="rf-panel" aria-labelledby="rf-basket-title">
                <div class="rf-panel-head">
                    <h2 class="rf-panel-title" id="rf-basket-title"><i class="fas fa-basket-shopping"></i> Your Basket</h2>
                    <span class="rf-basket-count" id="rf-basket-count"></span>
                </div>
                <div class="rf-panel-body">
                    <div id="username-form" style="{{ $cartUser ? 'display: none;' : '' }}">
                        <div class="rf-user-box">
                            <label for="cart-username">Who are you buying for?</label>
                            <input type="text" id="cart-username" class="rf-input" placeholder="In-game username" maxlength="50" pattern="[A-Za-z0-9_ ]+" value="{{ $cartUser }}" autocomplete="off">
                            <button type="button" onclick="setCartUser()" class="rf-btn rf-btn-primary" style="width: 100%;"><i class="fas fa-check"></i> Continue</button>
                            <div id="user-error" class="rf-field-error" style="display: none;"></div>
                        </div>
                    </div>

                    <div id="username-display" style="{{ $cartUser ? '' : 'display: none;' }}">
                        <div class="rf-user-box">
                            <label>Shopping as</label>
                            <div class="rf-user-name" id="current-cart-username">{{ $cartUser }}</div>
                            <button type="button" onclick="changeCartUser()" class="rf-btn rf-btn-steel rf-btn-sm" style="width: 100%;"><i class="fas fa-right-left"></i> Change user</button>
                        </div>

                        <div class="rf-cart" id="cart-items">
                            <div class="rf-cart-empty"><i class="fas fa-basket-shopping"></i>Your basket is empty</div>
                        </div>

                        <div class="rf-total">
                            <span>TOTAL</span>
                            <strong id="cart-total">$0.00</strong>
                        </div>

                        <label class="rf-terms">
                            <input type="checkbox" id="terms-checkbox">
                            <span>I agree to the <a href="{{ route('store.terms') }}" target="_blank">Terms &amp; Conditions</a> and understand all sales are final with no refunds.</span>
                        </label>

                        <div class="rf-pay">
                            <button type="button" onclick="checkout('paypal')" class="rf-btn rf-btn-paypal" id="paypal-checkout-btn" disabled><i class="fab fa-paypal"></i> Checkout with PayPal</button>
                            <button type="button" onclick="openCryptoModal()" class="rf-btn rf-btn-steel" id="coinbase-checkout-btn"><i class="fab fa-bitcoin"></i> Pay with crypto</button>
                            <button type="button" onclick="showClearBasketModal()" class="rf-btn rf-btn-ghost rf-btn-sm"><i class="fas fa-trash-can"></i> Clear basket</button>
                        </div>
                        <p class="rf-secure"><i class="fas fa-lock"></i> Payments are handled by PayPal. We never see your card details.</p>
                    </div>
                </div>
            </section>
        </aside>
    </div>

    {{-- Phones: shortcut to the basket once it has items --}}
    <a href="#rf-basket" class="rf-basket-bar" id="rf-basket-bar">
        <span><i class="fas fa-basket-shopping"></i> Basket &middot; <span id="rf-basket-bar-count">0</span></span>
        <span id="rf-basket-bar-total">$0.00</span>
    </a>
</div>

{{-- Confirmation modal --}}
<div id="confirmation-modal" class="rf-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <div class="rf-panel rf-modal-box">
        <div class="rf-panel-body">
            <div class="rf-modal-icon"><i class="fas fa-triangle-exclamation"></i></div>
            <h3 id="confirm-title">Confirm Action</h3>
            <p id="confirm-message">Are you sure?</p>
            <div class="rf-modal-actions">
                <button type="button" class="rf-btn rf-btn-steel" onclick="hideConfirmationModal()">Cancel</button>
                <button type="button" class="rf-btn rf-btn-primary" id="confirm-action-btn" onclick="executeConfirmation()">Confirm</button>
            </div>
        </div>
    </div>
</div>

{{-- Crypto modal --}}
<div id="cryptoModal" class="rf-modal" role="dialog" aria-modal="true" aria-labelledby="crypto-title">
    <div class="rf-panel rf-modal-box">
        <div class="rf-panel-body">
            <div class="rf-modal-icon"><i class="fab fa-bitcoin"></i></div>
            <h3 id="crypto-title">Crypto Payments</h3>
            <p>Automatic crypto checkout is temporarily disabled. To pay with Bitcoin, Ethereum or other cryptocurrencies, <strong style="color: var(--rf-white);">open a support ticket</strong> on our Discord.</p>
            <div class="rf-modal-actions" style="flex-direction: column; align-items: stretch;">
                <a href="{{ config('services.discord.invite_url') }}" target="_blank" rel="noopener" class="rf-btn rf-btn-primary"><i class="fab fa-discord"></i> Join our Discord</a>
                <button type="button" class="rf-link-btn" onclick="closeCryptoModal()" style="margin-top: 0.4rem;">Maybe later</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let currentView = 'grid';
let currentCategory = 'all';
let currentUsername = @json((string) $cartUser);
let confirmationCallback = null;
const csrfToken = @json(csrf_token());

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// Modals
function showConfirmationModal(title, message, callback, actionText = 'Confirm') {
    document.getElementById('confirm-title').textContent = title;
    document.getElementById('confirm-message').textContent = message;
    document.getElementById('confirm-action-btn').textContent = actionText;
    confirmationCallback = callback;
    document.getElementById('confirmation-modal').style.display = 'flex';
}
function hideConfirmationModal() {
    document.getElementById('confirmation-modal').style.display = 'none';
    confirmationCallback = null;
}
function executeConfirmation() {
    if (confirmationCallback) {
        confirmationCallback();
        hideConfirmationModal();
    }
}
function showClearBasketModal() {
    showConfirmationModal('Clear Basket', 'Are you sure you want to clear all items from your basket?', clearCartItems, 'Clear Basket');
}
function openCryptoModal() {
    document.getElementById('cryptoModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeCryptoModal() {
    document.getElementById('cryptoModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}
document.querySelectorAll('.rf-modal').forEach(function (modal) {
    modal.addEventListener('click', function (e) {
        if (e.target !== modal) return;
        modal.id === 'cryptoModal' ? closeCryptoModal() : hideConfirmationModal();
    });
});

// Username
function setUserState(hasUser) {
    document.getElementById('rf-store-page').classList.toggle('has-user', hasUser);
}
function setCartUser() {
    const username = $('#cart-username').val().trim();
    if (!username) { showError('Please enter a username'); return; }
    if (!/^[A-Za-z0-9_ ]+$/.test(username)) { showError('Username can only contain letters, numbers, underscores, and spaces'); return; }

    $.post('/store/set-user', { username: username, _token: csrfToken })
        .done(function (response) {
            currentUsername = response.username;
            $('#current-cart-username').text(response.username);
            $('#username-form').hide();
            $('#username-display').show();
            $('.add-to-cart-btn').show();
            setUserState(true);
        })
        .fail(function () { showError('Failed to set username. Please try again.'); });
}
function changeCartUser() {
    $.post('/store/clear-user', { _token: csrfToken })
        .done(function () {
            currentUsername = '';
            $('#cart-username').val('');
            $('#username-display').hide();
            $('#username-form').show();
            $('.add-to-cart-btn').hide();
            setUserState(false);
            loadCart();
        });
}
function showError(message) {
    $('#user-error').text(message).show();
    setTimeout(() => $('#user-error').hide(), 3000);
}

// Categories and view
$('.category-btn[data-category]').click(function () {
    currentCategory = $(this).data('category');
    $('.category-btn[data-category]').removeClass('active');
    $(this).addClass('active');
    $('#category-title').text(currentCategory === 'all' ? 'Showing all items' : 'Showing ' + $(this).text().trim());
    filterProducts();
});
$('.view-toggle-btn').click(function () {
    currentView = $(this).data('view');
    $('.view-toggle-btn').removeClass('active');
    $(this).addClass('active');
    $('#products-container').toggleClass('is-list', currentView === 'list');
});
function filterProducts() {
    $('.product-card').each(function () {
        const cardCategory = $(this).data('category');
        $(this).toggle(currentCategory === 'all' || cardCategory == currentCategory);
    });
}
function toggleBundle(productId) {
    const bundle = $(`#bundle-${productId}`);
    const icon = $(`#bundle-icon-${productId}`);
    bundle.toggleClass('expanded');
    icon.toggleClass('fa-chevron-down', !bundle.hasClass('expanded')).toggleClass('fa-chevron-up', bundle.hasClass('expanded'));
}

// Cart
function addToCart(productId) {
    if (!currentUsername) { showError('Please set your username first'); return; }
    const quantityInput = $(`#quantity-${productId}`);
    const quantity = parseInt(quantityInput.val(), 10) || 1;

    $.post('/store/add-to-cart', { product_id: productId, quantity: quantity, _token: csrfToken })
        .done(function () {
            quantityInput.val(1);
            loadCart();
        })
        .fail(function () { alert('Failed to add item to cart'); });
}
function loadCart() {
    $.get('/store/cart').done(function (response) { renderCart(response.cart, response.total); });
}
function renderCart(cart, total) {
    const cartItems = $('#cart-items');
    const paypalBtn = $('#paypal-checkout-btn');
    const coinbaseBtn = $('#coinbase-checkout-btn');
    const items = Object.values(cart || {});
    const count = items.reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0);
    $('#rf-basket-count').text(count ? count + (count === 1 ? ' item' : ' items') : '');
    $('#rf-basket-bar').toggleClass('has-items', count > 0);
    $('#rf-basket-bar-count').text(count + (count === 1 ? ' item' : ' items'));
    $('#rf-basket-bar-total').text('$' + (items.length ? total : '0.00'));

    if (items.length === 0) {
        cartItems.html('<div class="rf-cart-empty"><i class="fas fa-basket-shopping"></i>Your basket is empty</div>');
        $('#cart-total').text('$0.00');
        paypalBtn.prop('disabled', true);
        coinbaseBtn.prop('disabled', true);
        return;
    }

    let html = '';
    items.forEach(item => {
        const qty = parseInt(item.quantity, 10);
        const id = parseInt(item.id, 10);
        const price = parseFloat(item.price);
        html += `
            <div class="rf-cart-item">
                <div class="rf-cart-row">
                    <div>
                        <div class="rf-cart-name">${escapeHtml(item.name)}</div>
                        <div class="rf-cart-each">$${price.toFixed(2)} each</div>
                    </div>
                    <button type="button" class="rf-cart-remove" onclick="removeFromCart(${id})" aria-label="Remove"><i class="fas fa-xmark"></i></button>
                </div>
                <div class="rf-cart-row">
                    <div class="rf-stepper">
                        <button type="button" onclick="updateQuantity(${id}, ${qty - 1})" aria-label="Decrease"><i class="fas fa-minus"></i></button>
                        <span>${qty}</span>
                        <button type="button" onclick="updateQuantity(${id}, ${qty + 1})" aria-label="Increase"><i class="fas fa-plus"></i></button>
                    </div>
                    <div class="rf-cart-sum">$${(price * qty).toFixed(2)}</div>
                </div>
            </div>`;
    });

    cartItems.html(html);
    $('#cart-total').text('$' + total);
    paypalBtn.prop('disabled', false);
    coinbaseBtn.prop('disabled', false);
}
function updateQuantity(productId, quantity) {
    $.post('/store/update-cart', { product_id: productId, quantity: parseInt(quantity, 10), _token: csrfToken })
        .done(function (response) { renderCart(response.cart, response.total); });
}
function removeFromCart(productId) {
    $.ajax({ url: '/store/remove-from-cart/' + productId, type: 'DELETE', data: { _token: csrfToken } })
        .done(function (response) { renderCart(response.cart, response.total); });
}
function clearCartItems() {
    $.post('/store/clear-cart', { _token: csrfToken }).done(function () { loadCart(); });
}

// Checkout (same request as the current store)
async function checkout(paymentMethod) {
    if (!currentUsername) { alert('Please set your username first'); return; }
    if (!document.getElementById('terms-checkbox').checked) {
        alert('Please agree to the Terms & Conditions before proceeding to checkout');
        return;
    }

    const cartResponse = await $.get('/store/cart');
    const cart = cartResponse.cart;
    if (Object.keys(cart).length === 0) { alert('Your basket is empty'); return; }

    const checkoutData = {
        user_id: currentUsername,
        payment_method: paymentMethod,
        items: Object.values(cart).map(item => ({
            product_id: parseInt(item.id),
            name: item.name,
            price: parseFloat(item.price),
            quantity: parseInt(item.quantity)
        })),
        currency: 'USD'
    };

    const btn = $('#paypal-checkout-btn');
    const originalHtml = btn.html();
    btn.html('<i class="fas fa-spinner fa-spin"></i> Processing...').prop('disabled', true);

    try {
        const response = await $.ajax({
            url: '/api/checkout',
            type: 'POST',
            data: JSON.stringify(checkoutData),
            contentType: 'application/json',
            dataType: 'json'
        });
        btn.html(originalHtml).prop('disabled', false);

        if (response.success && (response.payment_url || response.checkout_url)) {
            window.open(response.payment_url || response.checkout_url, '_blank');
        } else {
            alert('Checkout failed: ' + (response.error || 'Unknown error'));
        }
    } catch (error) {
        console.error('Checkout error:', error);
        btn.html(originalHtml).prop('disabled', false);
        let errorMessage = 'Checkout failed: ';
        if (error.responseJSON && error.responseJSON.error) errorMessage += error.responseJSON.error;
        else if (error.responseJSON && error.responseJSON.message) errorMessage += error.responseJSON.message;
        else errorMessage += 'Please try again';
        alert(errorMessage);
    }
}

$(document).ready(function () {
    loadCart();
    $('#cart-username').on('keypress', function (e) { if (e.which === 13) setCartUser(); });
});
</script>
@endpush
