import httpStatus from 'http-status';
import { CatalogService } from '../services';

export class CatalogController {

	public async list ( req, res ) {
		passThrough( res, async () => {
			const response = await new CatalogService().get( req.path );
			res.status( httpStatus.OK ).send( response );
		} );
	}

	public async getLogo ( req, res ) {
		passThrough( res, async () => {
			const catalogService = new CatalogService();
			const response = await catalogService.getLogo( req.path );

			res.set( 'Content-Type', 'image/png' );
			res.set( 'Content-Length', response.length );
			res.set( 'Cache-Control', 'public, max-age=3600' );
			res.end( response );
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