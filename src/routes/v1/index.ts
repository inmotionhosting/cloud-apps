const express = require( 'express' );
import service from './service.routes';
import catalog from './catalog.routes';
import docs from './doc.routes';

const router = express();

const defaultRoutes = [
	{
		path: '/services',
		route: service,
	},
	{
		path: '/catalog',
		route: catalog,
	},
	{
		path: '/docs',
		route: docs,
	},
];

defaultRoutes.forEach( ( route ) => {
	router.use( route.path, route.route );
} );

export default router;