import httpStatus from 'http-status';
import { CatalogService } from '../services';

export class CatalogController {

	public async list ( req, res ) {
		passThrough( res, async () => {
			const response = await new CatalogService().get( req.path );
			res.status( httpStatus.OK ).json( response );
		} );
	}
	public async getLogo( req, res ) {
		passThrough( res, async () => {
			const catalogService = new CatalogService();
			catalogService.setResourcePath( '/api/assetsvc/v1/ns/default' );
			const response = await catalogService.get( req.path );
			res.status( httpStatus.OK ).json( response );
		} );
	}
}
async function passThrough ( res, cb ) {
	try {
		await cb();
	} catch ( err ) {
		console.log( err );
		res.status( httpStatus.INTERNAL_SERVER_ERROR ).json( {
			message: 'Failed fetching catalog item'
		} );
	}
}