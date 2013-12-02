$(document).ready(function() {
	$('.date_epoch').each(function() {
		var epoch = $(this).html();
		var date = new Date(epoch * 1000);
		$(this).html(date.toString());
	});
});