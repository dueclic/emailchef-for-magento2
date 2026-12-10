define(['uiComponent', 'ko', 'Magento_Checkout/js/model/payment/place-order-hooks'], function (Component, ko, hooks) {
    'use strict';

    return Component.extend({
        defaults: {template: 'Dueclic_Emailchef/consent'},

        initialize: function () {
            this._super();
            this.subscribed = ko.observable(false);
            hooks.requestModifiers.push(function (headers, payload) {
                if (payload.paymentMethod) {
                    var data = payload.paymentMethod.additional_data || {};
                    data.emailchef_subscribe = this.subscribed() ? '1' : '0';
                    payload.paymentMethod.additional_data = data;
                }
            }.bind(this));
            return this;
        }
    });
});
