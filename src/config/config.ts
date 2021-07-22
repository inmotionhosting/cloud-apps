let local = {};
try {
	local = require( './local.config' ).default;
} catch ( ex ) {
}

export default { ...{
	env: process.env.NODE_ENV,
	port: 4000,
	clusterUrl: '',
	clusterBearerToken: '',
	mongoose: {
		url: 'mongodb://mongodb:27017',
		options: {
			useCreateIndex: true,
			useNewUrlParser: true,
			useUnifiedTopology: true,
		},
	}
}, ...local };