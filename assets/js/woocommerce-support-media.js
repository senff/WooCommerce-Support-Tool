/**
* @preserve WooCommerce Support | Media Library Filter | @senff | GPL2 Licensed
*/

(function($) {
    'use strict';

    // Grid view filter
    if (typeof wp !== 'undefined' && typeof wp.media !== 'undefined') {
        var AllFilter = wp.media.view.AttachmentFilters.All;

        wp.media.view.AttachmentFilters.All = AllFilter.extend({
            createFilters: function() {
                AllFilter.prototype.createFilters.apply(this, arguments);
                _.extend(this.filters, {
                    'woocommerce-support': {
                        text: wooCommerceSupportMedia.filterLabel,
                        props: {
                            woocommerce_support: '1'
                        },
                        priority: 50
                    }
                });
            }
        });
    }


}(jQuery));
