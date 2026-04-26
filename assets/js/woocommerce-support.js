/**
* @preserve WooCommerce Support | @senff | GPL2 Licensed
*/

(function($) {
	$('body').on('click','#woocommerce-support-popup .woocommerce-support-close-button',function(){
		$('.woocommerce-support-module').remove();
	});

	$('body').on('click','#woocommerce-support-popup .woocommerce-support-copy-button',function(){
		imageURL = $(this).parent().find('a').attr('href');
		copyToClipboard(imageURL);
		$('.woocommerce-support-module').remove();
	});

	$('#wp-admin-bar-woocommerce-support-button').on('click','a',function(se){
		screenshotThis();
		se.preventDefault();
		$(this).html(wooCommerceSupport.creating).addClass('working');
	});


}(jQuery));


function copyToClipboard(str) {
	const el = document.createElement('textarea');
	el.value = str;
	document.body.appendChild(el);
	el.select();
	document.execCommand('copy');
	document.body.removeChild(el);
}


function screenshotThis(){
	html2canvas(document.body, {
		x: window.scrollX,
		y: window.scrollY,
		width: window.innerWidth,
		height: window.innerHeight,
	}).then(function(canvas) {

		var dataURL = canvas.toDataURL();
		jQuery.ajax({
			url: ajaxurl,
			type: 'POST',
			data: {
				action: 'save_canvas',
				image: dataURL,
				nonce: wooCommerceSupport.nonce
			},
			success: function(response) {
				filepath = response.substring(0, response.indexOf(","));
				imageid = response.slice(response.indexOf(',') + 1);
				jQuery('body').append('<div id="woocommerce-support-overlay" class="woocommerce-support-module"><div id="woocommerce-support-popup" class="woocommerce-support-module"><h2>' + wooCommerceSupport.success + '</h2><form>' + wooCommerceSupport.screenshotSaved.replace('%s', imageid) + '<br><a href="'+filepath+'/'+imageid+'.png" target="_blank">'+filepath+'/'+imageid+'.png</a><br><button class="woocommerce-support-close-button button-secondary">' + wooCommerceSupport.close + '</button><button class="woocommerce-support-copy-button button-primary">' + wooCommerceSupport.closeAndCopy + '</form></div></div>');
				jQuery('#wp-admin-bar-woocommerce-support-button a').html(wooCommerceSupport.screenshotPage).removeClass('working');
			},
			error: function(xhr, status, error) {
				alert(wooCommerceSupport.saveFailed)
			}
		});
	});
}
